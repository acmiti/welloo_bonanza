<?php
// api/draw_winners.php — winners list (with contact numbers) and the "awarded" tick for the
// draw manager. Un-ticking an awarded winner is admin-only.
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth.php';

check_access(['admin', 'draw_manager']);

$role   = $_SESSION['role'] ?? '';
$userId = (int) $_SESSION['user_id'];

function respond(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $rows = $pdo->query(
            "SELECT e.id, e.name, e.phone, e.district, e.town, e.dealer, e.won_at,
                    e.awarded, e.awarded_at, e.verification_status, u.username AS awarded_by_name,
                    b.batch_name, wd.title AS draw_title
             FROM bonanza_entries e
             LEFT JOIN draw_batches b ON b.id = e.batch_id
             LEFT JOIN weekly_draws wd ON wd.winner_entry_id = e.id AND wd.status = 'completed'
             LEFT JOIN users u ON u.id = e.awarded_by
             WHERE e.is_winner = 1
             ORDER BY e.won_at DESC, e.id DESC"
        )->fetchAll();
        respond(200, ['status' => 'success', 'can_unaward' => $role === 'admin', 'winners' => $rows]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        respond(405, ['status' => 'error', 'message' => 'Method Not Allowed']);
    }

    $body    = json_decode(file_get_contents('php://input'), true) ?: [];
    $entryId = (int) ($body['entry_id'] ?? 0);
    $awarded = !empty($body['awarded']);
    if (($body['action'] ?? '') !== 'award' || $entryId <= 0) {
        respond(400, ['status' => 'error', 'message' => 'A valid entry_id is required']);
    }

    if ($awarded) {
        $stmt = $pdo->prepare(
            "UPDATE bonanza_entries SET awarded = 1, awarded_at = NOW(), awarded_by = :u
             WHERE id = :id AND is_winner = 1 AND awarded = 0"
        );
        $stmt->execute([':u' => $userId, ':id' => $entryId]);
    } else {
        if ($role !== 'admin') {
            respond(403, ['status' => 'error', 'message' => 'Only the admin can remove an awarded mark']);
        }
        $stmt = $pdo->prepare(
            "UPDATE bonanza_entries SET awarded = 0, awarded_at = NULL, awarded_by = NULL
             WHERE id = :id AND is_winner = 1 AND awarded = 1"
        );
        $stmt->execute([':id' => $entryId]);
    }

    if ($stmt->rowCount() === 0) {
        respond(409, ['status' => 'error', 'message' => 'Nothing changed — the winner was already in that state']);
    }
    respond(200, ['status' => 'success']);
} catch (PDOException $e) {
    respond(500, ['status' => 'error', 'message' => 'Database error — has migration 09 been run?']);
}
