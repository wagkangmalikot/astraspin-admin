<?php

declare(strict_types=1);

/** Games and promo codes. */
final class Catalog
{
    public static function games(Request $req): array
    {
        $rows = Db::all('SELECT * FROM games ORDER BY featured DESC, category, name');
        // Play counts come from bet transactions in the last 30 days.
        $plays = Db::all("SELECT game, COUNT(*) AS plays, SUM(amount) AS wagered FROM transactions
                          WHERE type = 'bet' AND created_at >= datetime('now', '-30 days') GROUP BY game");
        $byName = array_column($plays, null, 'game');
        foreach ($rows as &$g) {
            $g['enabled'] = (bool) $g['enabled'];
            $g['featured'] = (bool) $g['featured'];
            $g['plays_30d'] = (int) ($byName[$g['name']]['plays'] ?? 0);
            $g['wagered_30d'] = (float) ($byName[$g['name']]['wagered'] ?? 0);
        }
        return ['data' => $rows];
    }

    /** PATCH /games/{id} — switch a game on/off or feature it in the lobby. */
    public static function updateGame(Request $req): array
    {
        $id = $req->params['id'];
        $game = Db::one('SELECT * FROM games WHERE id = ?', [$id]) ?? throw new HttpError(404, 'Game not found.');
        foreach (['enabled', 'featured'] as $field) {
            if (!array_key_exists($field, $req->body)) {
                continue;
            }
            if (!is_bool($req->body[$field])) {
                throw new HttpError(422, "$field must be true or false.", [$field => 'Must be true or false.']);
            }
            $value = (int) $req->body[$field];
            if ($value !== (int) $game[$field]) {
                Db::run("UPDATE games SET $field = ? WHERE id = ?", [$value, $id]);
                $label = $field === 'enabled' ? ($value ? 'Enabled' : 'Disabled') : ($value ? 'Featured' : 'Unfeatured');
                Audit::log($req->staffId(), "game.$field", 'game', $id, "$label {$game['name']}");
            }
        }
        $row = Db::one('SELECT * FROM games WHERE id = ?', [$id]);
        $row['enabled'] = (bool) $row['enabled'];
        $row['featured'] = (bool) $row['featured'];
        return ['data' => $row];
    }

    public static function promos(Request $req): array
    {
        $rows = Db::all('SELECT * FROM promos ORDER BY active DESC, ends_at DESC');
        return ['data' => array_map([self::class, 'promoOut'], $rows)];
    }

    /** POST /promos */
    public static function createPromo(Request $req): array
    {
        $data = self::validatePromo($req->body);
        if (Db::value('SELECT 1 FROM promos WHERE code = ?', [$data['code']])) {
            throw new HttpError(422, 'Please fix the highlighted fields.', ['code' => 'This code already exists.']);
        }
        Db::run(
            'INSERT INTO promos (code, name, type, value, max_bonus, min_deposit, max_uses, starts_at, ends_at, active, created_at)
             VALUES (:code, :name, :type, :value, :max_bonus, :min_deposit, :max_uses, :starts_at, :ends_at, :active, :created_at)',
            $data + ['created_at' => now()],
        );
        $id = (int) Db::get()->lastInsertId();
        Audit::log($req->staffId(), 'promo.create', 'promo', $id, "Created {$data['code']}");
        http_response_code(201);
        return ['data' => self::promoOut(Db::one('SELECT * FROM promos WHERE id = ?', [$id]))];
    }

    /** PATCH /promos/{id} — edit any field, including switching it on or off. */
    public static function updatePromo(Request $req): array
    {
        $id = $req->params['id'];
        $promo = Db::one('SELECT * FROM promos WHERE id = ?', [$id]) ?? throw new HttpError(404, 'Promo not found.');
        $merged = array_merge(self::promoOut($promo), $req->body);
        $data = self::validatePromo($merged);
        if ($data['code'] !== $promo['code'] && Db::value('SELECT 1 FROM promos WHERE code = ?', [$data['code']])) {
            throw new HttpError(422, 'Please fix the highlighted fields.', ['code' => 'This code already exists.']);
        }
        Db::run(
            'UPDATE promos SET code = :code, name = :name, type = :type, value = :value, max_bonus = :max_bonus, min_deposit = :min_deposit,
             max_uses = :max_uses, starts_at = :starts_at, ends_at = :ends_at, active = :active WHERE id = :id',
            $data + ['id' => $id],
        );
        $what = array_keys($req->body) === ['active'] ? ($data['active'] ? 'Activated' : 'Paused') : 'Edited';
        Audit::log($req->staffId(), 'promo.update', 'promo', $id, "$what {$data['code']}");
        return ['data' => self::promoOut(Db::one('SELECT * FROM promos WHERE id = ?', [$id]))];
    }

    public static function deletePromo(Request $req): array
    {
        $id = $req->params['id'];
        $promo = Db::one('SELECT * FROM promos WHERE id = ?', [$id]) ?? throw new HttpError(404, 'Promo not found.');
        if ($promo['uses'] > 0) {
            throw new HttpError(409, 'This code has already been used, so it can only be paused, not deleted.');
        }
        Db::run('DELETE FROM promos WHERE id = ?', [$id]);
        Audit::log($req->staffId(), 'promo.delete', 'promo', $id, "Deleted {$promo['code']}");
        return ['data' => null];
    }

    /** Check every promo field and return clean values, or throw 422 with a message per field. */
    private static function validatePromo(array $in): array
    {
        $e = [];
        $code = strtoupper(trim((string) ($in['code'] ?? '')));
        if (!preg_match('/^[A-Z0-9]{4,16}$/', $code)) {
            $e['code'] = '4–16 letters or numbers, no spaces.';
        }
        $name = trim((string) ($in['name'] ?? ''));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 60) {
            $e['name'] = '3–60 characters.';
        }
        $type = $in['type'] ?? '';
        if (!in_array($type, ['percent', 'fixed'], true)) {
            $e['type'] = 'Choose percent or fixed.';
        }
        $value = $in['value'] ?? null;
        if (!is_numeric($value) || $value <= 0 || ($type === 'percent' && $value > 200)) {
            $e['value'] = $type === 'percent' ? 'Between 1 and 200%.' : 'Must be more than 0.';
        }
        $max = $in['max_bonus'] ?? null;
        if (!is_numeric($max) || $max <= 0) {
            $e['max_bonus'] = 'Must be more than 0.';
        }
        $min = $in['min_deposit'] ?? 0;
        if (!is_numeric($min) || $min < 0) {
            $e['min_deposit'] = 'Cannot be negative.';
        }
        $maxUses = $in['max_uses'] ?? null;
        if ($maxUses !== null && $maxUses !== '' && (!is_numeric($maxUses) || (int) $maxUses < 1)) {
            $e['max_uses'] = 'Leave empty for unlimited, or at least 1.';
        }
        $start = (string) ($in['starts_at'] ?? '');
        $end = (string) ($in['ends_at'] ?? '');
        $isDate = fn(string $d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        if (!$isDate($start)) {
            $e['starts_at'] = 'Pick a start date.';
        }
        if (!$isDate($end)) {
            $e['ends_at'] = 'Pick an end date.';
        } elseif ($isDate($start) && $end < $start) {
            $e['ends_at'] = 'Must be on or after the start date.';
        }
        if ($e) {
            throw new HttpError(422, 'Please fix the highlighted fields.', $e);
        }
        return [
            'code' => $code, 'name' => $name, 'type' => $type, 'value' => (float) $value, 'max_bonus' => (float) $max,
            'min_deposit' => (float) $min, 'max_uses' => ($maxUses === null || $maxUses === '') ? null : (int) $maxUses,
            'starts_at' => $start, 'ends_at' => $end, 'active' => !empty($in['active']) ? 1 : 0,
        ];
    }

    private static function promoOut(array $p): array
    {
        $p['active'] = (bool) $p['active'];
        $p['max_uses'] = $p['max_uses'] === null ? null : (int) $p['max_uses'];
        $p['uses'] = (int) $p['uses'];
        return $p;
    }
}
