<?php
// api/operator_draw.php — the draw manager's only draw endpoint.
// GET  -> current draw state: a countdown until the scheduled time, then the wheel slices for
//         display (never phone numbers or other dealers' entries).
// POST {action: "spin"} -> the single allowed spin, only once the scheduled time has arrived:
//         the server picks and records the winner.
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/weekly_draw.php';

check_access(['draw_manager']);

$userId = (int) $_SESSION['user_id'];

function respond(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

function winner_payload(array $row): array
{
    return [
        'id'       => (int) $row['id'],
        'label'    => $row['name'],
        'name'     => $row['name'],
        'town'     => $row['town'],
        'district' => $row['district'],
        'dealer'   => $row['dealer'],
    ];
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $draw = $pdo->query(
            "SELECT *, GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), scheduled_at)) AS seconds_until
             FROM weekly_draws WHERE status = 'ready' ORDER BY id DESC LIMIT 1"
        )->fetch();

        if ($draw && (int) $draw['seconds_until'] > 0) {
            // Not yet time: only the countdown. No names are sent to the screen early.
            respond(200, [
                'status'        => 'success',
                'state'         => 'waiting',
                'draw_id'       => (int) $draw['id'],
                'title'         => $draw['title'],
                'dealer_label'  => $draw['dealer_label'],
                'scheduled_at'  => $draw['scheduled_at'],
                'seconds_until' => (int) $draw['seconds_until'],
            ]);
        }

        if ($draw) {
            $eligible = wd_eligible_entries($pdo, wd_parse_ids($draw['batch_ids']), json_decode($draw['dealers'], true) ?: [], $draw['scheduled_at']);
            respond(200, [
                'status'       => 'success',
                'state'        => empty($eligible) ? 'empty' : 'ready',
                'draw_id'      => (int) $draw['id'],
                'title'        => $draw['title'],
                'dealer_label' => $draw['dealer_label'],
                'cutoff'       => $draw['scheduled_at'],
                'pool'         => wd_display_pool($eligible),
            ]);
        }

        $last = $pdo->query(
            "SELECT d.*, e.id AS w_id, e.name, e.town, e.district, e.dealer
             FROM weekly_draws d JOIN bonanza_entries e ON e.id = d.winner_entry_id
             WHERE d.status = 'completed' ORDER BY d.id DESC LIMIT 1"
        )->fetch();
        if ($last) {
            respond(200, [
                'status'       => 'success',
                'state'        => 'completed',
                'title'        => $last['title'],
                'dealer_label' => $last['dealer_label'],
                'drawn_at'     => $last['drawn_at'],
                'winner'       => winner_payload(['id' => $last['w_id']] + $last),
            ]);
        }

        respond(200, ['status' => 'success', 'state' => 'none']);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        respond(405, ['status' => 'error', 'message' => 'Method Not Allowed']);
    }

    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    if (($body['action'] ?? '') !== 'spin') {
        respond(400, ['status' => 'error', 'message' => 'Unknown action']);
    }
    $drawId = (int) ($body['draw_id'] ?? 0);

    $pdo->beginTransaction();

    // Row lock + status check: the second of two simultaneous spins always sees 'completed'.
    $stmt = $pdo->prepare("SELECT *, TIMESTAMPDIFF(SECOND, NOW(), scheduled_at) AS seconds_until FROM weekly_draws WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $drawId]);
    $draw = $stmt->fetch();
    if (!$draw || $draw['status'] !== 'ready') {
        $pdo->rollBack();
        respond(409, ['status' => 'error', 'message' => 'This draw has already been completed or is not open. Please contact the admin.']);
    }
    if ((int) $draw['seconds_until'] > 0) {
        $pdo->rollBack();
        respond(403, ['status' => 'error', 'message' => 'The draw has not started yet.']);
    }

    $eligible = wd_eligible_entries($pdo, wd_parse_ids($draw['batch_ids']), json_decode($draw['dealers'], true) ?: [], $draw['scheduled_at']);
    if (empty($eligible)) {
        $pdo->rollBack();
        respond(404, ['status' => 'error', 'message' => 'No eligible entries remain for this draw. Please contact the admin.']);
    }

    // Entries with a bulk multiplier carry that many tokens, as in the existing draw.
    $tokens = [];
    foreach ($eligible as $row) {
        for ($i = 0, $n = max(1, (int) $row['multiplier']); $i < $n; $i++) {
            $tokens[] = $row;
        }
    }
    $winnerRow = $tokens[random_int(0, count($tokens) - 1)];

    $mark = $pdo->prepare("UPDATE bonanza_entries SET is_winner = 1, won_at = NOW() WHERE id = :id AND is_winner = 0");
    $mark->execute([':id' => $winnerRow['id']]);
    if ($mark->rowCount() === 0) {
        $pdo->rollBack();
        respond(409, ['status' => 'error', 'message' => 'The selected entry was already recorded as a winner. Please contact the admin.']);
    }

    $pdo->prepare(
        "UPDATE weekly_draws SET status = 'completed', winner_entry_id = :w, pool_entries = :n, pool_hash = :h,
                drawn_by = :u, drawn_at = NOW() WHERE id = :id"
    )->execute([
        ':w' => $winnerRow['id'], ':n' => count($eligible), ':h' => wd_pool_hash($eligible),
        ':u' => $userId, ':id' => $drawId,
    ]);
    wd_log($pdo, $drawId, 'drawn', $userId, 'winner_entry_id=' . $winnerRow['id'] . '; pool_entries=' . count($eligible) . '; tokens=' . count($tokens) . '; pool_hash=' . wd_pool_hash($eligible));
    $pdo->commit();

    respond(200, ['status' => 'success', 'winner' => winner_payload($winnerRow)]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    respond(500, ['status' => 'error', 'message' => 'Database error — please contact the admin.']);
}
