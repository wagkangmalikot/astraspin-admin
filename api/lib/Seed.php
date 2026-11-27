<?php

declare(strict_types=1);

/**
 * Creates the schema and fills it with made-up demo data.
 * mt_srand() makes the data the same on every rebuild.
 */
final class Seed
{
    public static function run(PDO $db): void
    {
        $db->exec(file_get_contents(__DIR__ . '/schema.sql'));
        mt_srand(2026);
        $db->beginTransaction();
        self::staff($db);
        $games = self::games($db);
        self::promos($db);
        self::playersAndTransactions($db, $games);
        self::auditHistory($db);
        $db->commit();
    }

    /** A little past activity so the audit log and dashboard aren't empty on first visit. */
    private static function auditHistory(PDO $db): void
    {
        $rows = [
            [1, 'promo.create', 'promo', 4, 'Created WEEKEND10', 10],
            [2, 'player.kyc_status', 'player', 12, 'pending → verified. Reason: ID and selfie match', 6],
            [4, 'wallet.adjust', 'player', 37, '+₱500.00. Reason: Goodwill credit for a failed game round', 5],
            [1, 'game.enabled', 'game', 16, 'Disabled Speed Baccarat', 4],
            [2, 'player.status', 'player', 58, 'active → suspended. Reason: Multiple accounts on one device', 3],
            [4, 'withdrawal.reject', 'player', 91, 'Withdrawal of ₱3,000.00. Note: Account name does not match', 2],
            [1, 'staff.active', 'staff', 5, 'Deactivated Ana Bautista', 2],
            [2, 'withdrawal.approve', 'player', 23, 'Withdrawal of ₱1,500.00', 1],
            [1, 'promo.update', 'promo', 3, 'Paused FREESPIN50', 1],
        ];
        $stmt = $db->prepare('INSERT INTO audit_log (staff_id, action, target_type, target_id, details, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($rows as [$staff, $action, $type, $target, $details, $days]) {
            $stmt->execute([$staff, $action, $type, $target, $details, self::daysAgo($days, mt_rand(30000, 60000))]);
        }
    }

    private static function staff(PDO $db): void
    {
        $hash = password_hash('demo1234', PASSWORD_DEFAULT);
        $rows = [
            ['Maria Santos', 'admin@astraspin.demo', 'admin', 1],
            ['Paolo Reyes', 'support@astraspin.demo', 'support', 1],
            ['Jenny Cruz', 'viewer@astraspin.demo', 'viewer', 1],
            ['Kevin Lim', 'kevin@astraspin.demo', 'support', 1],
            ['Ana Bautista', 'ana@astraspin.demo', 'viewer', 0],
        ];
        $stmt = $db->prepare('INSERT INTO staff (name, email, password_hash, role, active, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($rows as $i => [$name, $email, $role, $active]) {
            $stmt->execute([$name, $email, $hash, $role, $active, self::daysAgo(400 - $i * 60)]);
        }
    }

    /** The same original games and studios as the AstraSpin lobby demo. */
    private static function games(PDO $db): array
    {
        $games = [
            ['golden-ox', 'Golden Ox Deluxe', 'AstraSpin Originals', 'slots', 95.8, 1, 1],
            ['jackpot-express', 'Jackpot Express', 'Reelforge Studios', 'slots', 95.8, 1, 0],
            ['pearl-lagoon', 'Pearl Lagoon Riches', 'Fortune Tide Gaming', 'slots', 96.9, 1, 0],
            ['carnival-fortune', 'Carnival Fortune 777', 'Lantern Gaming', 'slots', 96.1, 1, 1],
            ['typhoon-reels', 'Typhoon Wilds', 'Reelforge Studios', 'slots', 95.5, 1, 0],
            ['mango-madness', 'Mango Mania Hold & Win', 'Fortune Tide Gaming', 'slots', 96.0, 1, 0],
            ['lucky-lantern', 'Lucky Lantern 888', 'Lantern Gaming', 'slots', 97.0, 1, 0],
            ['volcano-gold', 'Volcano Blaze Jackpot', 'Reelforge Studios', 'slots', 95.9, 1, 0],
            ['coral-kingdom', 'Coral Kingdom Treasures', 'Fortune Tide Gaming', 'slots', 96.3, 1, 0],
            ['jade-terrace', 'Jade Terrace Fortunes', 'Lantern Gaming', 'slots', 96.6, 1, 0],
            ['cash-vault-spins', 'Cash Vault Spins', 'Reelforge Studios', 'slots', 95.7, 1, 0],
            ['starlight-bay', 'Moonlit Bay Riches', 'Fortune Tide Gaming', 'slots', 96.8, 1, 0],
            ['royal-poker', 'Royal Poker', 'Lantern Gaming', 'table', 98.2, 1, 0],
            ['classic-blackjack', 'Blackjack Classic', 'Lantern Gaming', 'table', 99.4, 1, 0],
            ['euro-roulette', 'European Roulette Pro', 'Reelforge Studios', 'table', 97.3, 1, 0],
            ['baccarat-gold', 'Speed Baccarat', 'Lantern Gaming', 'table', 98.9, 0, 0],
            ['live-sic-bo', 'Live Sic Bo Deluxe', 'Ace Dynasty Live', 'live', 97.2, 1, 1],
            ['live-baccarat', 'Live Baccarat Squeeze', 'Ace Dynasty Live', 'live', 98.9, 1, 0],
            ['live-roulette', 'Live Auto Roulette', 'Ace Dynasty Live', 'live', 97.3, 1, 0],
            ['live-money-wheel', 'Live Money Wheel', 'Ace Dynasty Live', 'live', 96.5, 0, 0],
            ['deep-sea-hunter', 'Deep Sea Hunter', 'Fortune Tide Gaming', 'fishing', 96.7, 1, 0],
            ['ocean-catch', 'Ocean Catch Arcade', 'Fortune Tide Gaming', 'fishing', 96.2, 1, 0],
            ['reef-raiders', 'Reef Raiders', 'Fortune Tide Gaming', 'fishing', 96.4, 1, 0],
            ['dragon-fishing', 'Dragon Tide Fishing', 'Lantern Gaming', 'fishing', 95.9, 1, 0],
        ];
        $stmt = $db->prepare('INSERT INTO games (slug, name, provider, category, rtp, enabled, featured) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($games as $g) {
            $stmt->execute($g);
        }
        return array_column($games, 1);
    }

    private static function promos(PDO $db): void
    {
        $rows = [
            ['WELCOME100', 'First deposit bonus', 'percent', 100, 1000, 100, 412, 5000, -90, 90, 1],
            ['RELOAD25', 'Weekly reload', 'percent', 25, 500, 200, 1288, null, -60, 30, 1],
            ['FREESPIN50', 'Free ₱50 on sign-up', 'fixed', 50, 50, 0, 3021, null, -120, -5, 0],
            ['WEEKEND10', 'Weekend cashback boost', 'percent', 10, 300, 500, 96, 2000, -10, 20, 1],
            ['VIP500', 'VIP monthly gift', 'fixed', 500, 500, 1000, 18, 100, -30, 0, 1],
        ];
        $stmt = $db->prepare('INSERT INTO promos (code, name, type, value, max_bonus, min_deposit, uses, max_uses, starts_at, ends_at, active, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($rows as [$code, $name, $type, $value, $max, $min, $uses, $maxUses, $start, $end, $active]) {
            $stmt->execute([$code, $name, $type, $value, $max, $min, $uses, $maxUses, self::dateIn($start), self::dateIn($end), $active, self::daysAgo(-$start + 2)]);
        }
    }

    private static function playersAndTransactions(PDO $db, array $gameNames): void
    {
        $first = ['Mark', 'Joy', 'Carlo', 'Bea', 'Rico', 'Liza', 'Jun', 'Mika', 'Paul', 'Rose', 'Arnel', 'Kris', 'Dennis', 'Grace', 'Noel', 'Ivy', 'Ryan', 'Tess', 'Leo', 'Faith'];
        $last = ['Garcia', 'Mendoza', 'Ramos', 'Torres', 'Flores', 'Navarro', 'Aquino', 'Castillo', 'Villanueva', 'Domingo', 'Salazar', 'Pascual', 'Rivera', 'Morales', 'Ocampo'];
        $regions = ['Metro Manila', 'Cebu', 'Davao', 'Laguna', 'Cavite', 'Pampanga', 'Iloilo', 'Batangas', 'Bulacan', 'Negros'];
        $methods = ['GCash', 'Maya', 'Bank transfer', 'Card'];

        $playerStmt = $db->prepare('INSERT INTO players (username, full_name, email, region, vip_level, status, kyc_status, balance, bonus, registered_at, last_login_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $txStmt = $db->prepare('INSERT INTO transactions (player_id, type, amount, method, game, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');

        for ($i = 1; $i <= 240; $i++) {
            $f = $first[mt_rand(0, count($first) - 1)];
            $l = $last[mt_rand(0, count($last) - 1)];
            $username = strtolower($f . '.' . $l) . mt_rand(10, 99);
            $regDays = mt_rand(1, 365);
            $status = self::pick(['active' => 88, 'suspended' => 7, 'self_excluded' => 5]);
            $kyc = self::pick(['verified' => 70, 'pending' => 22, 'rejected' => 8]);
            $vip = self::pick([0 => 55, 1 => 25, 2 => 12, 3 => 6, 4 => 2]);
            $lastLogin = max(0, $regDays - mt_rand(0, $regDays));
            $lastLogin = min($lastLogin, mt_rand(0, 40));

            $balance = 0.0;
            $rows = [];
            $count = mt_rand(2, 18) + $vip * 6;
            for ($t = 0; $t < $count; $t++) {
                $daysAgo = mt_rand(0, min($regDays, 60));
                $when = self::daysAgo($daysAgo, mt_rand(0, 86399));
                $roll = mt_rand(1, 100);
                $game = null;
                $method = null;
                $txStatus = 'completed';
                if ($roll <= 30 || $balance < 100) {
                    $type = 'deposit';
                    $amount = [100, 200, 500, 1000, 2000, 5000][mt_rand(0, 3 + min($vip, 2))];
                    $method = $methods[mt_rand(0, 3)];
                    $txStatus = mt_rand(1, 100) <= 5 ? 'failed' : 'completed';
                } elseif ($roll <= 40) {
                    $type = 'withdrawal';
                    $amount = round(min($balance, mt_rand(2, 30) * 100), 2);
                    $method = $methods[mt_rand(0, 2)];
                    $txStatus = $daysAgo <= 2 && mt_rand(1, 100) <= 60 ? 'pending' : 'completed';
                } elseif ($roll <= 72) {
                    $type = 'bet';
                    $amount = [10, 20, 50, 100, 200][mt_rand(0, 4)] * mt_rand(1, 5);
                    $game = $gameNames[mt_rand(0, count($gameNames) - 1)];
                } elseif ($roll <= 95) {
                    $type = 'win';
                    $amount = [10, 20, 50, 100, 200][mt_rand(0, 4)] * mt_rand(1, 6);
                    $game = $gameNames[mt_rand(0, count($gameNames) - 1)];
                } else {
                    $type = 'bonus';
                    $amount = [50, 100, 250][mt_rand(0, 2)];
                }
                if ($amount <= 0) {
                    continue;
                }
                if ($txStatus !== 'failed') {
                    $balance += in_array($type, ['deposit', 'win', 'bonus'], true) ? $amount : -$amount;
                    $balance = max(0, $balance);
                }
                $rows[] = [$type, $amount, $method, $game, $txStatus, $when];
            }

            $playerStmt->execute([
                $username,
                "$f $l",
                $username . '@mail.demo',
                $regions[mt_rand(0, count($regions) - 1)],
                $vip,
                $status,
                $kyc,
                round($balance, 2),
                mt_rand(0, 4) === 0 ? mt_rand(1, 10) * 50 : 0,
                self::daysAgo($regDays, mt_rand(0, 86399)),
                self::daysAgo($lastLogin, mt_rand(0, 86399)),
            ]);
            $playerId = (int) $db->lastInsertId();
            foreach ($rows as $r) {
                $txStmt->execute([$playerId, ...$r]);
            }
        }
    }

    /** Weighted random choice: ['a' => 70, 'b' => 30]. */
    private static function pick(array $weights): string|int
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $value => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $value;
            }
        }
        return array_key_first($weights);
    }

    private static function daysAgo(int $days, int $seconds = 36000): string
    {
        $t = strtotime('today') - $days * 86400 + $seconds;
        return gmdate('Y-m-d H:i:s', min($t, time()));
    }

    private static function dateIn(int $days): string
    {
        return gmdate('Y-m-d', strtotime('today') + $days * 86400);
    }
}
