<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

function apiCallTypeTotals(PDO $pdo, array $range): array
{
    $call = dashboardMappings()['call'];
    $classification = dashboardMappings()['callClassification'];

    $query = 'SELECT COALESCE(SUM(is_emergency), 0) AS emergency,
                     COALESCE(SUM(is_non_emergency), 0) AS non_emergency
              FROM (
                  SELECT c.' . apiIdentifier($call['columns']['id']) . ' AS call_id,
                         MAX(CASE WHEN LOWER(TRIM(t.' . apiIdentifier($classification['lookup_name']) . ')) = :emergency_type THEN 1 ELSE 0 END) AS is_emergency,
                         MAX(CASE WHEN LOWER(TRIM(t.' . apiIdentifier($classification['lookup_name']) . ')) = :non_emergency_type THEN 1 ELSE 0 END) AS is_non_emergency
                  FROM ' . apiIdentifier($call['table']) . ' c
                  LEFT JOIN ' . apiIdentifier($classification['details_table']) . ' d
                    ON d.' . apiIdentifier($classification['details_call_id']) . ' = c.' . apiIdentifier($call['columns']['id']) . '
                  LEFT JOIN ' . apiIdentifier($classification['lookup_table']) . ' t
                    ON t.' . apiIdentifier($classification['lookup_id']) . ' = d.' . apiIdentifier($classification['details_type_id']) . '
                  WHERE c.' . apiIdentifier($call['columns']['date']) . ' >= :range_start
                    AND c.' . apiIdentifier($call['columns']['date']) . ' < :range_end
                  GROUP BY c.' . apiIdentifier($call['columns']['id']) . '
              ) classified';

    $statement = $pdo->prepare($query);
    $statement->execute([
        'emergency_type' => 'emergency call',
        'non_emergency_type' => 'non emergency call',
        'range_start' => $range[0],
        'range_end' => $range[1],
    ]);
    $totals = $statement->fetch(PDO::FETCH_ASSOC);
    return [
        'emergency' => (int) $totals['emergency'],
        'nonEmergency' => (int) $totals['non_emergency'],
    ];
}

function apiLoadMonthlyCallRows(PDO $pdo, array $range, array $statusValues, array $mapping): array
{
    $dateColumn = apiIdentifier($mapping['columns']['date']);
    $parameters = [
        'range_start' => $range[0],
        'range_end' => $range[1],
    ];
    $selects = [
        'DATE(' . $dateColumn . ') AS report_date',
        'COUNT(*) AS incoming',
    ];

    foreach (['answered', 'missed', 'pending', 'handled'] as $metric) {
        $columnKey = $metric === 'handled' ? 'handled' : 'status';
        if ($mapping['columns'][$columnKey] === '') {
            $selects[] = 'NULL AS `' . $metric . '`';
            continue;
        }

        $column = apiIdentifier($mapping['columns'][$columnKey]);
        $placeholders = [];
        foreach ($statusValues[$metric] as $index => $value) {
            $parameter = $metric . '_' . $index;
            $placeholders[] = ':' . $parameter;
            $parameters[$parameter] = strtolower(trim($value));
        }
        $selects[] = $placeholders
            ? 'SUM(CASE WHEN LOWER(TRIM(' . $column . ')) IN (' . implode(', ', $placeholders) . ') THEN 1 ELSE 0 END) AS `' . $metric . '`'
            : '0 AS `' . $metric . '`';
    }

    if ($mapping['columns']['completed'] !== '') {
        $completedColumn = apiIdentifier($mapping['columns']['completed']);
        $selects[] = 'SUM(CASE WHEN ' . $completedColumn . ' IS NOT NULL AND '
            . $completedColumn . " <> '0000-00-00 00:00:00' THEN 1 ELSE 0 END) AS `completed`";
    } else {
        $selects[] = 'NULL AS `completed`';
    }

    $query = 'SELECT ' . implode(', ', $selects)
        . ' FROM ' . apiIdentifier($mapping['table'])
        . ' WHERE ' . $dateColumn . ' >= :range_start AND ' . $dateColumn . ' < :range_end'
        . ' GROUP BY DATE(' . $dateColumn . ') ORDER BY report_date';
    $statement = $pdo->prepare($query);
    $statement->execute($parameters);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

try {
    [$start, $end, $period] = apiDateRange();
    $pdo = apiEnsureConnection();
    $statusValues = [
        'answered' => apiConfiguredValues('DASHBOARD_CALL_ANSWERED_VALUES') ?: ['ANSWERED'],
        'missed' => apiConfiguredValues('DASHBOARD_CALL_MISSED_VALUES') ?: ['ABANDONED'],
        'pending' => apiConfiguredValues('DASHBOARD_CALL_PENDING_VALUES') ?: ['RINGING'],
        'handled' => apiConfiguredValues('DASHBOARD_CALL_HANDLED_VALUES') ?: ['ANSWERED'],
    ];
    $missingClassifiers = array_keys(array_filter($statusValues, static fn(array $values): bool => !$values));
    $totals = ['incoming' => 0, 'answered' => 0, 'missed' => 0, 'emergency' => 0, 'nonEmergency' => 0, 'pending' => 0, 'completed' => 0];
    $mapping = dashboardMappings()['call'];
    $dailyRows = [];

    if ($period === 'month') {
        $rows = apiLoadMonthlyCallRows($pdo, [$start, $end], $statusValues, $mapping);
        $totals = ['incoming' => 0, 'answered' => 0, 'missed' => 0, 'emergency' => 0, 'nonEmergency' => 0, 'pending' => 0, 'completed' => 0];
        foreach ($rows as $row) {
            foreach (['incoming', 'answered', 'missed', 'pending', 'completed'] as $metric) {
                if ($row[$metric] !== null) {
                    $totals[$metric] += (int) $row[$metric];
                }
            }
            $dailyRows[$row['report_date']] = $row;
        }

        $timeline = ['labels' => [], 'incoming' => [], 'handled' => []];
        $monthStart = new DateTimeImmutable($start);
        $monthEnd = new DateTimeImmutable($end);
        for ($date = $monthStart; $date < $monthEnd; $date = $date->modify('+1 day')) {
            $key = $date->format('Y-m-d');
            $row = $dailyRows[$key] ?? [];
            $timeline['labels'][] = $date->format('M j');
            $timeline['incoming'][] = (int) ($row['incoming'] ?? 0);
            $timeline['handled'][] = ($row['handled'] ?? null) === null ? 0 : (int) $row['handled'];
        }
        $hourlyDistribution = $timeline['incoming'];
        $empty = $totals['incoming'] === 0;
    } else {
        $rows = apiLoadMappedRows(
            $pdo,
            'call',
            ['id', 'date', 'status', 'type'],
            [$start, $end]
        );
        $totals['incoming'] = count($rows);
        $hours = array_fill(0, 24, ['incoming' => 0, 'handled' => 0]);

        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? '');
            if (apiValueIn($status, $statusValues['answered'])) $totals['answered']++;
            if (apiValueIn($status, $statusValues['missed'])) $totals['missed']++;
            if (apiValueIn($status, $statusValues['pending'])) $totals['pending']++;
            $completedAt = (string) ($row['completed'] ?? '');
            if ($completedAt !== '' && $completedAt !== '0000-00-00 00:00:00') $totals['completed']++;

            $hour = apiDateTimeHour($row['date'] ?? null);
            if ($hour !== null) {
                $hours[$hour]['incoming']++;
                $isHandled = $mapping['columns']['handled'] !== '' && apiValueIn((string) ($row['handled'] ?? ''), $statusValues['handled']);
                if ($isHandled) $hours[$hour]['handled']++;
            }
        }
        $timeline = [
            'labels' => array_map(static fn(int $hour): string => sprintf('%02d:00', $hour), range(0, 23)),
            'incoming' => array_column($hours, 'incoming'),
            'handled' => array_column($hours, 'handled'),
        ];
        $hourlyDistribution = $timeline['incoming'];
        $empty = !$rows;
    }

    $callTypeTotals = apiCallTypeTotals($pdo, [$start, $end]);
    $totals['emergency'] = $callTypeTotals['emergency'];
    $totals['nonEmergency'] = $callTypeTotals['nonEmergency'];

    foreach ([
        'answered' => 'answered', 'missed' => 'missed', 'pending' => 'pending',
    ] as $classifier => $metric) {
        if (!$statusValues[$classifier]) $totals[$metric] = null;
    }
    if ($mapping['columns']['completed'] === '') {
        $totals['completed'] = null;
    }
    $dateType = apiColumnType($pdo, 'call', 'date');
    $timelineSupported = $period === 'month'
        ? in_array($dateType, ['date', 'datetime', 'timestamp'], true)
        : in_array($dateType, ['datetime', 'timestamp'], true);
    $hourlySupported = $period !== 'month' && $timelineSupported;
    $handledSupported = $mapping['columns']['handled'] !== '' && $statusValues['handled'];
    $missingOptional = [];
    if ($mapping['columns']['handled'] === '') {
        $missingOptional[] = $period === 'month'
            ? 'handled column (monthly handled trend unavailable)'
            : 'handled column (daily handled trend unavailable)';
    }
    if ($mapping['columns']['completed'] === '') {
        $missingOptional[] = 'call end time column (completed call total unavailable)';
    }
    if (!$handledSupported && $mapping['columns']['handled'] !== '') {
        $missingOptional[] = 'handled value mapping';
    }
    if (!$timelineSupported) {
        $missingOptional[] = $period === 'month'
            ? 'date column (monthly charts unavailable)'
            : 'date/time column with a time component (hourly charts unavailable)';
    }
    apiRespond([
        'panel' => 'call',
        'database' => ['enabled' => true, 'connected' => true, 'latencyMs' => apiDatabaseLatency($pdo)],
        'period' => $period,
        'totals' => $totals,
        'timeline' => [
            'granularity' => $period === 'month' ? 'day' : 'hour',
            'labels' => $timelineSupported ? $timeline['labels'] : null,
            'incoming' => $timelineSupported ? $timeline['incoming'] : null,
            'handled' => $timelineSupported && $handledSupported ? $timeline['handled'] : null,
        ],
        'answeredMissed' => [$totals['answered'], $totals['missed']],
        'distribution' => $timelineSupported ? $hourlyDistribution : null,
        'hourlyDistribution' => $period === 'month' ? null : ($timelineSupported ? $hourlyDistribution : null),
        'missingClassifiers' => $missingClassifiers,
        'missingOptional' => $missingOptional,
        'hourlySupported' => $hourlySupported,
        'empty' => $empty,
    ]);
} catch (Throwable $exception) {
    apiHandleException($exception, 'Call analytics endpoint failed');
}
