<?php
// Shared helpers for the weekly dealer draw (admin setup + operator spin).

function wd_parse_ids(string $csv): array
{
    return array_values(array_unique(array_filter(array_map('intval', explode(',', $csv)), fn($id) => $id > 0)));
}

/**
 * Entries that can win this draw: not yet a winner, in the chosen batches, nominating one of the
 * chosen dealer spellings, and whose mobile number has not already won.
 */
function wd_eligible_entries(PDO $pdo, array $batchIds, array $dealers, ?string $cutoff = null): array
{
    if (empty($batchIds) || empty($dealers)) {
        return [];
    }

    $params = [];
    $cutoffSql = '';
    if ($cutoff !== null) {
        $cutoffSql = ' AND e.created_at <= :cutoff';
        $params[':cutoff'] = $cutoff;
    }
    $batchKeys = [];
    foreach ($batchIds as $i => $id) {
        $batchKeys[] = ":b{$i}";
        $params[":b{$i}"] = $id;
    }
    $dealerKeys = [];
    foreach (array_values($dealers) as $i => $dealer) {
        $dealerKeys[] = ":d{$i}";
        $params[":d{$i}"] = $dealer;
    }

    $sql = "SELECT e.id, e.name, e.district, e.town, e.dealer, e.batch_id, e.multiplier
            FROM bonanza_entries e
            WHERE e.batch_id IN (" . implode(', ', $batchKeys) . ")
              AND e.is_winner = 0
              AND e.dealer IN (" . implode(', ', $dealerKeys) . ")" . $cutoffSql . "
              AND NOT EXISTS (
                  SELECT 1 FROM bonanza_entries w
                  WHERE w.is_winner = 1
                    AND RIGHT(REPLACE(w.phone, ' ', ''), 9) = RIGHT(REPLACE(e.phone, ' ', ''), 9)
              )
            ORDER BY e.id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function wd_pool_hash(array $rows): string
{
    $parts = [];
    foreach ($rows as $r) {
        $parts[] = $r['id'] . ':' . max(1, (int) $r['multiplier']);
    }
    return hash('sha256', implode(',', $parts));
}

function wd_log(PDO $pdo, int $drawId, string $action, ?int $userId, string $detail = ''): void
{
    $pdo->prepare("INSERT INTO draw_events (weekly_draw_id, action, user_id, detail) VALUES (:d, :a, :u, :t)")
        ->execute([':d' => $drawId, ':a' => $action, ':u' => $userId, ':t' => $detail]);
}

/**
 * Wheel slices for display only. Distinct real entries, shuffled, repeated until there are enough
 * slices that a small pool doesn't look limited. Only eligible entries ever appear.
 */
function wd_display_pool(array $rows, int $minSlices = 24): array
{
    $entries = [];
    foreach ($rows as $r) {
        $entries[] = [
            'id'       => (int) $r['id'],
            'label'    => $r['name'],
            'name'     => $r['name'],
            'district' => $r['district'],
            'town'     => $r['town'],
            'dealer'   => $r['dealer'],
        ];
    }
    $n = count($entries);
    if ($n === 0) {
        return [];
    }

    $shuffle = static function (array $list): array {
        for ($i = count($list) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
        }
        return $list;
    };

    $out = [];
    do {
        $cycle = $shuffle($entries);
        if ($n > 1 && !empty($out) && end($out)['id'] === $cycle[0]['id']) {
            [$cycle[0], $cycle[1]] = [$cycle[1], $cycle[0]];
        }
        $out = array_merge($out, $cycle);
    } while (count($out) < $minSlices);

    return $out;
}
