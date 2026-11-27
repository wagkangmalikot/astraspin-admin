<?php

declare(strict_types=1);

/**
 * Sign-in tokens and role-based access control.
 *
 * Tokens are signed with HMAC-SHA256 (the same idea as a JWT): base64(payload).base64(signature).
 * The server keeps no session, so it works on serverless hosting where every request may hit a
 * new instance. The staff row is still re-read on every request, so a deactivated account or a
 * changed role takes effect immediately.
 */
final class Auth
{
    private const TTL = 8 * 60 * 60; // 8 hours

    /** Which permissions each role has. The front end gets this list too, to hide what you can't use. */
    public const ROLES = [
        'admin' => [
            'dashboard.view', 'players.view', 'players.update', 'wallet.adjust', 'transactions.view',
            'withdrawals.review', 'games.view', 'games.update', 'promos.view', 'promos.manage',
            'staff.view', 'staff.manage', 'audit.view',
        ],
        'support' => [
            'dashboard.view', 'players.view', 'players.update', 'wallet.adjust', 'transactions.view',
            'withdrawals.review', 'games.view', 'promos.view', 'audit.view',
        ],
        'viewer' => ['dashboard.view', 'players.view', 'transactions.view', 'games.view', 'promos.view'],
    ];

    /** Largest single balance adjustment each role may make. */
    public const ADJUST_LIMIT = ['admin' => 100000, 'support' => 5000];

    public static function login(string $email, string $password): array
    {
        $staff = Db::one('SELECT * FROM staff WHERE email = ?', [strtolower(trim($email))]);
        // Same message for "no such user" and "wrong password", so the form doesn't reveal which emails exist.
        if (!$staff || !password_verify($password, $staff['password_hash'])) {
            throw new HttpError(401, 'Email or password is incorrect.');
        }
        if (!$staff['active']) {
            throw new HttpError(403, 'This account has been deactivated.');
        }
        $payload = ['sub' => (int) $staff['id'], 'exp' => time() + self::TTL];
        return ['token' => self::sign($payload), 'staff' => self::publicStaff($staff)];
    }

    public static function requireStaff(): array
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/^Bearer\s+(\S+)$/', $header, $m)) {
            throw new HttpError(401, 'Please sign in.');
        }
        $payload = self::verify($m[1]);
        if ($payload === null || $payload['exp'] < time()) {
            throw new HttpError(401, 'Your session has expired. Please sign in again.');
        }
        $staff = Db::one('SELECT * FROM staff WHERE id = ?', [$payload['sub']]);
        if (!$staff || !$staff['active']) {
            throw new HttpError(401, 'This account is no longer active.');
        }
        return self::publicStaff($staff);
    }

    public static function can(array $staff, string $permission): bool
    {
        return in_array($permission, self::ROLES[$staff['role']] ?? [], true);
    }

    public static function requirePermission(array $staff, string $permission): void
    {
        if (!self::can($staff, $permission)) {
            throw new HttpError(403, "Your role ({$staff['role']}) can't do this.");
        }
    }

    public static function publicStaff(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'email' => $row['email'],
            'role' => $row['role'],
            'active' => (bool) $row['active'],
            'created_at' => $row['created_at'],
            'permissions' => self::ROLES[$row['role']] ?? [],
        ];
    }

    private static function secret(): string
    {
        return getenv('APP_SECRET') ?: 'local-dev-secret-change-me';
    }

    private static function sign(array $payload): string
    {
        $body = self::b64(json_encode($payload));
        return $body . '.' . self::b64(hash_hmac('sha256', $body, self::secret(), true));
    }

    private static function verify(string $token): ?array
    {
        [$body, $sig] = array_pad(explode('.', $token, 2), 2, '');
        $expected = self::b64(hash_hmac('sha256', $body, self::secret(), true));
        // hash_equals compares in constant time, so the signature can't be guessed byte by byte.
        if (!hash_equals($expected, $sig)) {
            return null;
        }
        $payload = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        return is_array($payload) && isset($payload['sub'], $payload['exp']) ? $payload : null;
    }

    private static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}

final class Audit
{
    public static function log(int $staffId, string $action, string $targetType, ?int $targetId, string $details): void
    {
        Db::run(
            'INSERT INTO audit_log (staff_id, action, target_type, target_id, details, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$staffId, $action, $targetType, $targetId, $details, now()],
        );
    }
}
