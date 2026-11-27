<?php

declare(strict_types=1);

final class Transactions
{
    private const TYPES = ['deposit', 'withdrawal', 'bet', 'win', 'bonus', 'adjustment'];
    private const STATUSES = ['completed', 'pending', 'failed', 'rejected'];

    /** GET /transactions */
    public static function index(Request $req): array
    {
        $where = [];
        $params = [];
        if ($type = $req->oneOf('type', self::TYPES)) {
            $where[] = 't.type = :type';
            $params['type'] = $type;
        }
        if ($status = $req->oneOf('status', self::STATUSES)) {
            $where[] = 't.status = :status';
            $params['status'] = $status;
        }
        $search = trim((string) ($req->query['search'] ?? ''));
        if ($search !== '') {
            $where[] = '(p.username LIKE :q OR t.game LIKE :q OR CAST(t.id AS TEXT) = :id)';
            $params['q'] = "%$search%";
            $params['id'] = ltrim($search, '#');
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            $date = $req->query[$key] ?? '';
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $where[] = "date(t.created_at) $op :$key";
                $params[$key] = $date;
            }
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        return paginate(
            "SELECT COUNT(*) FROM transactions t JOIN players p ON p.id = t.player_id $whereSql",
            "SELECT t.*, p.username FROM transactions t JOIN players p ON p.id = t.player_id $whereSql ORDER BY t.created_at DESC, t.id DESC",
            $params,
            $req->int('page', 1),
            $req->int('per_page', 25, 5, 100),
        );
    }

    /** POST /transactions/{id}/review — approve or reject a pending withdrawal. */
    public static function review(Request $req): array
    {
        $id = $req->params['id'];
        $tx = Db::one('SELECT * FROM transactions WHERE id = ?', [$id]) ?? throw new HttpError(404, 'Transaction not found.');
        if ($tx['type'] !== 'withdrawal' || $tx['status'] !== 'pending') {
            throw new HttpError(409, 'Only pending withdrawals can be reviewed.');
        }
        $decision = $req->body['decision'] ?? '';
        if (!in_array($decision, ['approve', 'reject'], true)) {
            throw new HttpError(422, 'Decision must be approve or reject.', ['decision' => 'Choose approve or reject.']);
        }
        $note = trim((string) ($req->body['note'] ?? ''));
        if ($decision === 'reject' && mb_strlen($note) < 5) {
            throw new HttpError(422, 'Please give a reason for rejecting.', ['note' => 'At least 5 characters.']);
        }

        $db = Db::get();
        $db->beginTransaction();
        try {
            $newStatus = $decision === 'approve' ? 'completed' : 'rejected';
            // The status check in WHERE stops two staff members from reviewing the same withdrawal twice.
            $changed = Db::run("UPDATE transactions SET status = ?, note = ? WHERE id = ? AND status = 'pending'", [$newStatus, $note ?: null, $id]);
            if ($changed === 0) {
                throw new HttpError(409, 'Someone else already reviewed this withdrawal.');
            }
            if ($decision === 'reject') {
                // The money was held when the withdrawal was requested, so a rejection returns it.
                Db::run('UPDATE players SET balance = balance + ? WHERE id = ?', [$tx['amount'], $tx['player_id']]);
            }
            Audit::log($req->staffId(), "withdrawal.$decision", 'player', (int) $tx['player_id'], "Withdrawal #$id of ₱" . number_format($tx['amount'], 2) . ($note ? ". Note: $note" : ''));
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return ['data' => Db::one('SELECT t.*, p.username FROM transactions t JOIN players p ON p.id = t.player_id WHERE t.id = ?', [$id])];
    }
}
