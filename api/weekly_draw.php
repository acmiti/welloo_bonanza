<?php
// api/weekly_draw.php — admin-only setup of the weekly dealer draw.
// GET  ?action=options&batch_ids=1,2 -> dealers / districts / cities with eligible counts for those batches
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
    if (($_GET['action'] ?? '') === 'options') {
        // Cascading lists: cities are limited to the chosen districts, dealers to the chosen
        // districts and cities, so the admin only sees choices that exist together.
        $ids       = wd_parse_ids((string) ($_GET['batch_ids'] ?? ''));
        $districts = wd_clean_list((string) ($_GET['districts'] ?? '[]'));
        $cities    = wd_clean_list((string) ($_GET['cities'] ?? '[]'));
        $out = ['dealers' => [], 'districts' => [], 'cities' => []];

        if (!empty($ids)) {
            $params = [];
            $batchKeys = [];
            foreach ($ids as $i => $id) {
                $batchKeys[] = ":b{$i}";
                $params[":b{$i}"] = $id;
            }
            $base = "batch_id IN (" . implode(', ', $batchKeys) . ") AND is_winner = 0";

            $in = static function (string $prefix, array $values, array &$params): string {
                $keys = [];
                foreach (array_values($values) as $i => $v) {
                    $keys[] = ":{$prefix}{$i}";
                    $params[":{$prefix}{$i}"] = $v;
                }
                return implode(', ', $keys);
            };

            $run = static function (PDO $pdo, string $col, string $where, array $params): array {
                $stmt = $pdo->prepare(
                    "SELECT {$col} AS value, COUNT(*) AS entries FROM bonanza_entries
                     WHERE {$where} AND {$col} <> '' GROUP BY {$col} ORDER BY entries DESC, {$col} ASC"
                );
                $stmt->execute($params);
                return $stmt->fetchAll();
            };

            $out['districts'] = $run($pdo, 'district', $base, $params);

            $cityWhere = $base;
            $cityParams = $params;
            if (!empty($districts)) {
                $cityWhere .= ' AND district IN (' . $in('cd', $districts, $cityParams) . ')';
            }
            $out['cities'] = $run($pdo, 'town', $cityWhere, $cityParams);

            $dealerWhere = $cityWhere;
            $dealerParams = $cityParams;
            if (!empty($cities)) {
                $dealerWhere .= ' AND town IN (' . $in('dc', $cities, $dealerParams) . ')';
            }
            $out['dealers'] = $run($pdo, 'dealer', $dealerWhere, $dealerParams);
        }
        respond(200, ['status' => 'success'] + $out);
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
        $filters = ['dealers' => wd_clean_list($body['dealers'] ?? []), 'districts' => wd_clean_list($body['districts'] ?? []), 'cities' => wd_clean_list($body['cities'] ?? [])];
        $label   = trim((string) ($body['dealer_label'] ?? ''));
        $when    = DateTime::createFromFormat('Y-m-d\TH:i', trim((string) ($body['scheduled_at'] ?? '')));

        if ($title === '' || empty($batches)) {
            respond(400, ['status' => 'error', 'message' => 'Title and at least one batch are required']);
        }
        if (!$when) {
            respond(400, ['status' => 'error', 'message' => 'A valid draw date and time is required']);
        }
        if ($label === '') {
            // No dealer / district / city chosen = an open draw over every entry in the chosen batches.
            $label = implode(' / ', array_merge($filters['dealers'], $filters['districts'], $filters['cities'])) ?: 'All entries';
        }

        $pdo->beginTransaction();
        $open = $pdo->query("SELECT id FROM weekly_draws WHERE status = 'ready' LIMIT 1 FOR UPDATE")->fetchColumn();
        if ($open) {
            $pdo->rollBack();
            respond(409, ['status' => 'error', 'message' => 'Another draw is already open. Close it before creating a new one.']);
        }

        $eligible = wd_eligible_entries($pdo, $batches, $filters, $when->format('Y-m-d H:i:00'), true);
        if (empty($eligible)) {
            $pdo->rollBack();
            respond(409, ['status' => 'error', 'message' => 'No eligible entries match those choices in the selected batches']);
        }

        $pdo->prepare(
            "INSERT INTO weekly_draws (title, batch_ids, dealer_label, dealers, districts, cities, scheduled_at, created_by)
             VALUES (:t, :b, :l, :d, :di, :ci, :s, :u)"
        )->execute([
            ':t' => $title, ':b' => implode(',', $batches), ':l' => $label,
            ':d' => json_encode($filters['dealers'], JSON_UNESCAPED_UNICODE),
            ':di' => json_encode($filters['districts'], JSON_UNESCAPED_UNICODE),
            ':ci' => json_encode($filters['cities'], JSON_UNESCAPED_UNICODE),
            ':s' => $when->format('Y-m-d H:i:00'), ':u' => $adminId,
        ]);
        $id = (int) $pdo->lastInsertId();
        wd_log($pdo, $id, 'created', $adminId, "label={$label}; " . wd_filters_text($filters) . "; eligible_entries=" . count($eligible) . "; batches=" . implode(',', $batches) . "; scheduled_at=" . $when->format('Y-m-d H:i'));
        $pdo->commit();

        respond(201, ['status' => 'success', 'id' => $id, 'eligible_entries' => count($eligible)]);
    }

    if ($action === 'update') {
        $id      = (int) ($body['id'] ?? 0);
        $title   = trim((string) ($body['title'] ?? ''));
        $batches = array_values(array_unique(array_filter(array_map('intval', (array) ($body['batch_ids'] ?? [])), fn($i) => $i > 0)));
        $filters = ['dealers' => wd_clean_list($body['dealers'] ?? []), 'districts' => wd_clean_list($body['districts'] ?? []), 'cities' => wd_clean_list($body['cities'] ?? [])];
        $label   = trim((string) ($body['dealer_label'] ?? ''));
        $when    = DateTime::createFromFormat('Y-m-d\TH:i', trim((string) ($body['scheduled_at'] ?? '')));

        if ($id <= 0 || $title === '' || empty($batches) || !$when) {
            respond(400, ['status' => 'error', 'message' => 'Title, start time and at least one batch are required']);
        }
        if ($label === '') {
            // No dealer / district / city chosen = an open draw over every entry in the chosen batches.
            $label = implode(' / ', array_merge($filters['dealers'], $filters['districts'], $filters['cities'])) ?: 'All entries';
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
        $eligible = wd_eligible_entries($pdo, $batches, $filters, $cutoff, true);
        if (empty($eligible)) {
            $pdo->rollBack();
            respond(409, ['status' => 'error', 'message' => 'No eligible entries match those choices in the selected batches by that time']);
        }

        $pdo->prepare(
            "UPDATE weekly_draws SET title = :t, batch_ids = :b, dealer_label = :l, dealers = :d, districts = :di, cities = :ci, scheduled_at = :s WHERE id = :id"
        )->execute([
            ':t' => $title, ':b' => implode(',', $batches), ':l' => $label,
            ':d' => json_encode($filters['dealers'], JSON_UNESCAPED_UNICODE),
            ':di' => json_encode($filters['districts'], JSON_UNESCAPED_UNICODE),
            ':ci' => json_encode($filters['cities'], JSON_UNESCAPED_UNICODE),
            ':s' => $cutoff, ':id' => $id,
        ]);
        wd_log($pdo, $id, 'edited', $adminId,
            "before: title={$cur['title']}; label={$cur['dealer_label']}; " . wd_filters_text(wd_filters_from_row($cur)) . "; batches={$cur['batch_ids']}; scheduled_at={$cur['scheduled_at']} | "
            . "after: title={$title}; label={$label}; " . wd_filters_text($filters) . "; batches=" . implode(',', $batches) . "; scheduled_at={$cutoff}; eligible_entries=" . count($eligible));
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
