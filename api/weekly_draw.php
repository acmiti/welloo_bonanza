<?php
// api/weekly_draw.php — admin-only setup of the weekly dealer draw.
// GET  ?action=dealers&batch_ids=1,2 -> dealer spellings + eligible counts for those batches
// GET                                 -> recent draws + event log
// POST create | reopen | close
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/weekly_draw.php';

check_access(['admin']);

$adminId = (int) $_SESSION['user_id'];

function respond(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (($_GET['action'] ?? '') === 'dealers') {
        $ids = wd_parse_ids((string) ($_GET['batch_ids'] ?? ''));
        if (empty($ids)) {
            respond(200, ['status' => 'success', 'dealers' => []]);
        }
        $keys = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $keys[] = ":b{$i}";
            $params[":b{$i}"] = $id;
        }
        $stmt = $pdo->prepare(
            "SELECT dealer, COUNT(*) AS entries FROM bonanza_entries
             WHERE batch_id IN (" . implode(', ', $keys) . ") AND is_winner = 0 AND dealer <> ''
             GROUP BY dealer ORDER BY entries DESC, dealer ASC"
        );
        $stmt->execute($params);
        respond(200, ['status' => 'success', 'dealers' => $stmt->fetchAll()]);
    }

    $draws = $pdo->query(
        "SELECT d.*, e.name AS winner_name, e.town AS winner_town, e.district AS winner_district
         FROM weekly_draws d LEFT JOIN bonanza_entries e ON e.id = d.winner_entry_id
         ORDER BY d.id DESC LIMIT 20"
    )->fetchAll();
    $events = $pdo->query(
        "SELECT ev.weekly_draw_id, ev.action, ev.detail, ev.created_at, u.username
         FROM draw_events ev LEFT JOIN users u ON u.id = ev.user_id
         ORDER BY ev.id DESC LIMIT 60"
    )->fetchAll();
    respond(200, ['status' => 'success', 'draws' => $draws, 'events' => $events]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['status' => 'error', 'message' => 'Method Not Allowed']);
}

$body   = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $body['action'] ?? '';

try {
    if ($action === 'create') {
        $title   = trim((string) ($body['title'] ?? ''));
        $batches = array_values(array_unique(array_filter(array_map('intval', (array) ($body['batch_ids'] ?? [])), fn($id) => $id > 0)));
        $dealers = array_values(array_unique(array_filter(array_map('trim', array_map('strval', (array) ($body['dealers'] ?? []))), fn($s) => $s !== '')));
        $label   = trim((string) ($body['dealer_label'] ?? ''));
        $when    = DateTime::createFromFormat('Y-m-d\TH:i', trim((string) ($body['scheduled_at'] ?? '')));

        if ($title === '' || empty($batches) || empty($dealers)) {
            respond(400, ['status' => 'error', 'message' => 'Title, at least one batch and at least one dealer are required']);
        }
        if (!$when) {
            respond(400, ['status' => 'error', 'message' => 'A valid draw date and time is required']);
        }
        if ($label === '') {
            $label = $dealers[0];
        }

        $pdo->beginTransaction();
        $open = $pdo->query("SELECT id FROM weekly_draws WHERE status = 'ready' LIMIT 1 FOR UPDATE")->fetchColumn();
        if ($open) {
            $pdo->rollBack();
            respond(409, ['status' => 'error', 'message' => 'Another draw is already open. Close it before creating a new one.']);
        }

        $eligible = wd_eligible_entries($pdo, $batches, $dealers, $when->format('Y-m-d H:i:00'));
        if (empty($eligible)) {
            $pdo->rollBack();
            respond(409, ['status' => 'error', 'message' => 'No eligible entries for that dealer in the selected batches']);
        }

        $pdo->prepare(
            "INSERT INTO weekly_draws (title, batch_ids, dealer_label, dealers, scheduled_at, created_by)
             VALUES (:t, :b, :l, :d, :s, :u)"
        )->execute([
            ':t' => $title, ':b' => implode(',', $batches), ':l' => $label,
            ':d' => json_encode($dealers, JSON_UNESCAPED_UNICODE), ':s' => $when->format('Y-m-d H:i:00'), ':u' => $adminId,
        ]);
        $id = (int) $pdo->lastInsertId();
        wd_log($pdo, $id, 'created', $adminId, "dealer={$label}; eligible_entries=" . count($eligible) . "; batches=" . implode(',', $batches) . "; scheduled_at=" . $when->format('Y-m-d H:i'));
        $pdo->commit();

        respond(201, ['status' => 'success', 'id' => $id, 'eligible_entries' => count($eligible)]);
    }

    if ($action === 'update') {
        $id      = (int) ($body['id'] ?? 0);
        $title   = trim((string) ($body['title'] ?? ''));
        $batches = array_values(array_unique(array_filter(array_map('intval', (array) ($body['batch_ids'] ?? [])), fn($i) => $i > 0)));
        $dealers = array_values(array_unique(array_filter(array_map('trim', array_map('strval', (array) ($body['dealers'] ?? []))), fn($s) => $s !== '')));
        $label   = trim((string) ($body['dealer_label'] ?? ''));
        $when    = DateTime::createFromFormat('Y-m-d\TH:i', trim((string) ($body['scheduled_at'] ?? '')));

        if ($id <= 0 || $title === '' || empty($batches) || empty($dealers) || !$when) {
            respond(400, ['status' => 'error', 'message' => 'Title, start time, at least one batch and at least one dealer are required']);
        }
        if ($label === '') {
            $label = $dealers[0];
        }

        $pdo->beginTransaction();
        $cur = $pdo->prepare("SELECT * FROM weekly_draws WHERE id = :id FOR UPDATE");
        $cur->execute([':id' => $id]);
        $cur = $cur->fetch();
        if (!$cur || $cur['status'] !== 'ready') {
            $pdo->rollBack();
            respond(409, ['status' => 'error', 'message' => 'Only an open draw that has not been spun can be edited. For a completed draw, use Cancel & Re-open.']);
        }

        $cutoff   = $when->format('Y-m-d H:i:00');
        $eligible = wd_eligible_entries($pdo, $batches, $dealers, $cutoff);
        if (empty($eligible)) {
            $pdo->rollBack();
            respond(409, ['status' => 'error', 'message' => 'No eligible entries for that dealer in the selected batches by that time']);
        }

        $pdo->prepare(
            "UPDATE weekly_draws SET title = :t, batch_ids = :b, dealer_label = :l, dealers = :d, scheduled_at = :s WHERE id = :id"
        )->execute([
            ':t' => $title, ':b' => implode(',', $batches), ':l' => $label,
            ':d' => json_encode($dealers, JSON_UNESCAPED_UNICODE), ':s' => $cutoff, ':id' => $id,
        ]);
        wd_log($pdo, $id, 'edited', $adminId,
            "before: title={$cur['title']}; dealer={$cur['dealer_label']}; batches={$cur['batch_ids']}; scheduled_at={$cur['scheduled_at']} | "
            . "after: title={$title}; dealer={$label}; batches=" . implode(',', $batches) . "; scheduled_at={$cutoff}; eligible_entries=" . count($eligible));
        $pdo->commit();

        respond(200, ['status' => 'success', 'message' => 'Draw updated (' . count($eligible) . ' eligible entries)']);
    }

    if ($action === 'reopen') {
        $id     = (int) ($body['id'] ?? 0);
        $reason = trim((string) ($body['reason'] ?? ''));
        if ($id <= 0 || $reason === '') {
            respond(400, ['status' => 'error', 'message' => 'Draw id and a reason are required']);
        }

        $pdo->beginTransaction();
        $draw = $pdo->prepare("SELECT * FROM weekly_draws WHERE id = :id FOR UPDATE");
        $draw->execute([':id' => $id]);
        $draw = $draw->fetch();
        if (!$draw || $draw['status'] !== 'completed') {
            $pdo->rollBack();
            respond(409, ['status' => 'error', 'message' => 'Only a completed draw can be cancelled and re-opened']);
        }
        $open = $pdo->query("SELECT id FROM weekly_draws WHERE status = 'ready' LIMIT 1 FOR UPDATE")->fetchColumn();
        if ($open) {
            $pdo->rollBack();
            respond(409, ['status' => 'error', 'message' => 'Another draw is already open. Close it first.']);
        }

        $pdo->prepare("UPDATE bonanza_entries SET is_winner = 0, won_at = NULL WHERE id = :id")
            ->execute([':id' => $draw['winner_entry_id']]);
        $pdo->prepare(
            "UPDATE weekly_draws SET status = 'ready', winner_entry_id = NULL, pool_entries = NULL, pool_hash = NULL,
                    drawn_by = NULL, drawn_at = NULL, redraw_count = redraw_count + 1 WHERE id = :id"
        )->execute([':id' => $id]);
        wd_log($pdo, $id, 'cancelled_reopened', $adminId, "reason={$reason}; cancelled_winner_entry_id={$draw['winner_entry_id']}");
        $pdo->commit();

        respond(200, ['status' => 'success', 'message' => 'Draw cancelled and re-opened for one more spin']);
    }

    if ($action === 'close') {
        $id     = (int) ($body['id'] ?? 0);
        $reason = trim((string) ($body['reason'] ?? ''));
        if ($id <= 0 || $reason === '') {
            respond(400, ['status' => 'error', 'message' => 'Draw id and a reason are required']);
        }

        $pdo->beginTransaction();
        $upd = $pdo->prepare("UPDATE weekly_draws SET status = 'closed' WHERE id = :id AND status = 'ready'");
        $upd->execute([':id' => $id]);
        if ($upd->rowCount() === 0) {
            $pdo->rollBack();
            respond(409, ['status' => 'error', 'message' => 'Only an open draw that has not been spun can be closed']);
        }
        wd_log($pdo, $id, 'closed', $adminId, "reason={$reason}");
        $pdo->commit();

        respond(200, ['status' => 'success', 'message' => 'Draw closed']);
    }

    respond(400, ['status' => 'error', 'message' => 'Unknown action']);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    respond(500, ['status' => 'error', 'message' => 'Database error — has migration 07 been run?']);
}
