<?php

declare(strict_types=1);

final class Players
{
    private const STATUSES = ['active', 'suspended', 'self_excluded'];
    private const KYC = ['verified', 'pending', 'rejected'];
    private const SORTS = ['username', 'balance', 'vip_level', 'registered_at', 'last_login_at'];

    /** GET /players — search, filter, sort and page on the server. */
    public static function index(Request $req): array
    {
        $where = [];
        $params = [];
        $search = trim((string) ($req->query['search'] ?? ''));
        if ($search !== '') {
            $where[] = '(username LIKE :q OR full_name LIKE :q OR email LIKE :q OR CAST(id AS TEXT) = :id)';
            $params['q'] = "%$search%";
            $params['id'] = ltrim($search, '#');
        }
        if ($status = $req->oneOf('status', self::STATUSES)) {
            $where[] = 'status = :status';
            $params['status'] = $status;
        }
        if ($kyc = $req->oneOf('kyc', self::KYC)) {
            $where[] = 'kyc_status = :kyc';
            $params['kyc'] = $kyc;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        // Column names can't be bound as parameters, so sort is checked against a whitelist instead.
        $sort = $req->oneOf('sort', self::SORTS) ?? 'registered_at';
        $dir = ($req->query['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';

        return paginate(
            "SELECT COUNT(*) FROM players $whereSql",
            "SELECT id, username, full_name, region, vip_level, status, kyc_status, balance, bonus, registered_at, last_login_at
             FROM players $whereSql ORDER BY $sort $dir, id DESC",
            $params,
            $req->int('page', 1),
            $req->int('per_page', 20, 5, 100),
        );
    }

    /** GET /players/{id} — profile plus recent transactions, totals and change history. */
    public static function show(Request $req): array
    {
        $id = $req->params['id'];
        $player = self::find($id);
        $totals = Db::one(
            "SELECT
               COALESCE(SUM(CASE WHEN type = 'deposit' AND status = 'completed' THEN amount END), 0) AS deposits,
               COALESCE(SUM(CASE WHEN type = 'withdrawal' AND status = 'completed' THEN amount END), 0) AS withdrawals,
               COALESCE(SUM(CASE WHEN type = 'bet' THEN amount END), 0) AS bets,
               COALESCE(SUM(CASE WHEN type = 'win' THEN amount END), 0) AS wins
             FROM transactions WHERE player_id = ?",
            [$id],
        );
        $recent = Db::all('SELECT * FROM transactions WHERE player_id = ? ORDER BY created_at DESC, id DESC LIMIT 15', [$id]);
        $history = Db::all(
            "SELECT a.*, s.name AS staff_name FROM audit_log a JOIN staff s ON s.id = a.staff_id
             WHERE a.target_type = 'player' AND a.target_id = ? ORDER BY a.id DESC LIMIT 20",
            [$id],
        );
        return ['data' => $player + ['totals' => $totals, 'recent_transactions' => $recent, 'history' => $history]];
    }

    /** PATCH /players/{id} — change account status or KYC status. */
    public static function update(Request $req): array
    {
        $id = $req->params['id'];
        $player = self::find($id);
        $changes = [];
        $errors = [];
        foreach (['status' => self::STATUSES, 'kyc_status' => self::KYC] as $field => $allowed) {
            if (!array_key_exists($field, $req->body)) {
                continue;
            }
            $value = $req->body[$field];
            if (!in_array($value, $allowed, true)) {
                $errors[$field] = 'Choose one of: ' . implode(', ', $allowed) . '.';
            } elseif ($value !== $player[$field]) {
                $changes[$field] = $value;
            }
        }
        if ($errors) {
            throw new HttpError(422, 'Please fix the highlighted fields.', $errors);
        }
        if (!$changes) {
            return ['data' => $player];
        }
        $reason = trim((string) ($req->body['reason'] ?? ''));
        if (mb_strlen($reason) < 5) {
            throw new HttpError(422, 'Please give a reason for this change.', ['reason' => 'At least 5 characters.']);
        }

        $sets = implode(', ', array_map(fn($f) => "$f = :$f", array_keys($changes)));
        Db::run("UPDATE players SET $sets WHERE id = :id", $changes + ['id' => $id]);
        foreach ($changes as $field => $value) {
            Audit::log($req->staffId(), "player.$field", 'player', $id, "{$player[$field]} → $value. Reason: $reason");
        }
        return ['data' => self::find($id)];
    }

    /** POST /players/{id}/adjust — credit or debit a balance, with a limit per role. */
    public static function adjust(Request $req): array
    {
        $id = $req->params['id'];
        $player = self::find($id);
        $amount = $req->body['amount'] ?? null;
        $reason = trim((string) ($req->body['reason'] ?? ''));
        $limit = Auth::ADJUST_LIMIT[$req->staff['role']] ?? 0;

        $errors = [];
        if (!is_numeric($amount) || (float) $amount == 0.0) {
            $errors['amount'] = 'Enter an amount other than zero. Use a minus sign to debit.';
        } elseif (abs((float) $amount) > $limit) {
            $errors['amount'] = 'Your role can adjust up to ₱' . number_format($limit) . ' at a time.';
        } elseif ($player['balance'] + (float) $amount < 0) {
            $errors['amount'] = 'This would make the balance negative.';
        }
        if (mb_strlen($reason) < 5) {
            $errors['reason'] = 'Give a reason of at least 5 characters.';
        }
        if ($errors) {
            throw new HttpError(422, 'Please fix the highlighted fields.', $errors);
        }

        $amount = round((float) $amount, 2);
        // Balance update, ledger entry and audit record succeed or fail together.
        $db = Db::get();
        $db->beginTransaction();
        try {
            Db::run('UPDATE players SET balance = balance + ? WHERE id = ?', [$amount, $id]);
            Db::run(
                "INSERT INTO transactions (player_id, type, amount, status, note, created_at) VALUES (?, 'adjustment', ?, 'completed', ?, ?)",
                [$id, $amount, $reason, now()],
            );
            $sign = $amount > 0 ? '+' : '−';
            Audit::log($req->staffId(), 'wallet.adjust', 'player', $id, "{$sign}₱" . number_format(abs($amount), 2) . ". Reason: $reason");
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return ['data' => self::find($id)];
    }

    private static function find(int $id): array
    {
        return Db::one('SELECT * FROM players WHERE id = ?', [$id]) ?? throw new HttpError(404, 'Player not found.');
    }
}
