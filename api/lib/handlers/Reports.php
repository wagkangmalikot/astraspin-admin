<?php

declare(strict_types=1);

/** Dashboard numbers, staff accounts and the audit log. */
final class Reports
{
    /** GET /dashboard — KPIs and 30-day series, all computed in SQL. */
    public static function dashboard(Request $req): array
    {
        $kpi = Db::one(
            "SELECT
               (SELECT COUNT(*) FROM players) AS players,
               (SELECT COUNT(*) FROM players WHERE registered_at >= datetime('now', '-30 days')) AS new_players_30d,
               (SELECT COUNT(*) FROM players WHERE last_login_at >= datetime('now', '-1 day')) AS active_24h,
               (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE type = 'deposit' AND status = 'completed' AND created_at >= datetime('now', '-30 days')) AS deposits_30d,
               (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE type = 'withdrawal' AND status = 'completed' AND created_at >= datetime('now', '-30 days')) AS withdrawals_30d,
               (SELECT COALESCE(SUM(CASE type WHEN 'bet' THEN amount WHEN 'win' THEN -amount END), 0) FROM transactions WHERE created_at >= datetime('now', '-30 days')) AS ggr_30d,
               (SELECT COUNT(*) FROM transactions WHERE type = 'withdrawal' AND status = 'pending') AS pending_withdrawals,
               (SELECT COUNT(*) FROM players WHERE kyc_status = 'pending') AS pending_kyc"
        );

        // One row per day for the last 30 days, including days with no activity.
        $daily = Db::all(
            "WITH RECURSIVE days(d) AS (
               SELECT date('now', '-29 days') UNION ALL SELECT date(d, '+1 day') FROM days WHERE d < date('now')
             )
             SELECT days.d AS date,
               COALESCE(SUM(CASE WHEN t.type = 'deposit' AND t.status = 'completed' THEN t.amount END), 0) AS deposits,
               COALESCE(SUM(CASE WHEN t.type = 'withdrawal' AND t.status = 'completed' THEN t.amount END), 0) AS withdrawals
             FROM days LEFT JOIN transactions t ON date(t.created_at) = days.d
             GROUP BY days.d ORDER BY days.d"
        );

        $topGames = Db::all(
            "SELECT game AS name, COUNT(*) AS plays, SUM(amount) AS wagered FROM transactions
             WHERE type = 'bet' AND created_at >= datetime('now', '-30 days') GROUP BY game ORDER BY wagered DESC LIMIT 5"
        );
        $methods = Db::all(
            "SELECT method, COUNT(*) AS count, SUM(amount) AS total FROM transactions
             WHERE type = 'deposit' AND status = 'completed' AND created_at >= datetime('now', '-30 days') GROUP BY method ORDER BY total DESC"
        );
        $recent = Db::all('SELECT a.*, s.name AS staff_name FROM audit_log a JOIN staff s ON s.id = a.staff_id ORDER BY a.id DESC LIMIT 6');

        return ['data' => ['kpi' => $kpi, 'daily' => $daily, 'top_games' => $topGames, 'deposit_methods' => $methods, 'recent_activity' => $recent]];
    }

    public static function staff(Request $req): array
    {
        $rows = Db::all('SELECT * FROM staff ORDER BY active DESC, id');
        return ['data' => array_map([Auth::class, 'publicStaff'], $rows), 'roles' => Auth::ROLES, 'adjust_limits' => Auth::ADJUST_LIMIT];
    }

    /** PATCH /staff/{id} — change role or deactivate. Admins can't lock themselves out. */
    public static function updateStaff(Request $req): array
    {
        $id = $req->params['id'];
        $target = Db::one('SELECT * FROM staff WHERE id = ?', [$id]) ?? throw new HttpError(404, 'Staff member not found.');
        if ($id === $req->staffId()) {
            throw new HttpError(409, "You can't change your own role or deactivate yourself.");
        }
        $changes = [];
        if (array_key_exists('role', $req->body)) {
            if (!array_key_exists($req->body['role'], Auth::ROLES)) {
                throw new HttpError(422, 'Unknown role.', ['role' => 'Choose admin, support or viewer.']);
            }
            $changes['role'] = $req->body['role'];
        }
        if (array_key_exists('active', $req->body)) {
            $changes['active'] = $req->body['active'] ? 1 : 0;
        }
        foreach ($changes as $field => $value) {
            if ((string) $value === (string) $target[$field]) {
                continue;
            }
            Db::run("UPDATE staff SET $field = ? WHERE id = ?", [$value, $id]);
            $details = $field === 'role' ? "{$target['name']}: {$target['role']} → $value" : ($value ? 'Reactivated ' : 'Deactivated ') . $target['name'];
            Audit::log($req->staffId(), "staff.$field", 'staff', $id, $details);
        }
        return ['data' => Auth::publicStaff(Db::one('SELECT * FROM staff WHERE id = ?', [$id]))];
    }

    public static function audit(Request $req): array
    {
        $where = '';
        $params = [];
        if ($type = $req->oneOf('target', ['player', 'game', 'promo', 'staff'])) {
            $where = 'WHERE a.target_type = :type';
            $params['type'] = $type;
        }
        return paginate(
            "SELECT COUNT(*) FROM audit_log a $where",
            "SELECT a.*, s.name AS staff_name, s.role AS staff_role FROM audit_log a JOIN staff s ON s.id = a.staff_id $where ORDER BY a.id DESC",
            $params,
            $req->int('page', 1),
            $req->int('per_page', 25, 5, 100),
        );
    }
}
