<?php
// Shared helpers for the weekly dealer draw (admin setup + operator spin).

function wd_parse_ids(string $csv): array
{
    return array_values(array_unique(array_filter(array_map('intval', explode(',', $csv)), fn($id) => $id > 0)));
}

/** Trimmed, de-duplicated list of non-empty strings from a request value or JSON string. */
function wd_clean_list($value): array
{
    if (is_string($value)) {
        $value = json_decode($value, true) ?: [];
    }
    return array_values(array_unique(array_filter(array_map('trim', array_map('strval', (array) $value)), fn($s) => $s !== '')));
}

/** The dealers / districts / cities a stored draw is limited to. */
function wd_filters_from_row(array $row): array
{
    return [
        'dealers'   => wd_clean_list($row['dealers'] ?? '[]'),
        'districts' => wd_clean_list($row['districts'] ?? '[]'),
        'cities'    => wd_clean_list($row['cities'] ?? '[]'),
    ];
}

/** True when a draw has no dealer / district / city limit — i.e. an "open" draw over all entries. */
function wd_is_open_draw(array $filters): bool
{
    return empty($filters['dealers']) && empty($filters['districts']) && empty($filters['cities']);
}

/**
 * Entries that can win this draw: not yet a winner, in the chosen batches, matching the chosen
 * filters (values inside one category are OR'd, categories are AND'd; at least one category is
 * required unless $allowUnfiltered is set for an open draw), submitted by the cutoff, and whose mobile number has not already won.
 */
function wd_eligible_entries(PDO $pdo, array $batchIds, array $filters, ?string $cutoff = null, bool $allowUnfiltered = false): array
{
    $columns = ['dealers' => 'dealer', 'districts' => 'district', 'cities' => 'town'];
    $hasFilter = false;
    foreach ($columns as $key => $col) {
        if (!empty($filters[$key])) {
            $hasFilter = true;
        }
    }
    if (empty($batchIds) || (!$hasFilter && !$allowUnfiltered)) {
        return [];
    }

    $params = [];
    $batchKeys = [];
    foreach ($batchIds as $i => $id) {
        $batchKeys[] = ":b{$i}";
        $params[":b{$i}"] = $id;
    }

    $filterSql = '';
    foreach ($columns as $key => $col) {
        if (empty($filters[$key])) {
            continue;
        }
        $keys = [];
        foreach (array_values($filters[$key]) as $i => $val) {
            $keys[] = ":{$key}{$i}";
            $params[":{$key}{$i}"] = $val;
        }
        $filterSql .= " AND e.{$col} IN (" . implode(', ', $keys) . ")";
    }

    if ($cutoff !== null) {
        $filterSql .= ' AND e.created_at <= :cutoff';
        $params[':cutoff'] = $cutoff;
    }

    $sql = "SELECT e.id, e.name, e.district, e.town, e.dealer, e.batch_id, e.multiplier
            FROM bonanza_entries e
            WHERE e.batch_id IN (" . implode(', ', $batchKeys) . ")
              AND e.is_winner = 0" . $filterSql . "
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

function wd_filters_text(array $f): string
{
    return 'dealers=[' . implode('|', $f['dealers']) . ']; districts=[' . implode('|', $f['districts']) . ']; cities=[' . implode('|', $f['cities']) . ']';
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
