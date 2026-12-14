<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

try {
    [$start, $end] = apiDateRange();
    $statusInput = $_GET['status'] ?? 'All Statuses';
    $categoryInput = $_GET['category'] ?? 'All Categories';
    if (!is_string($statusInput) || !is_string($categoryInput)) {
        apiRespond(['error' => 'Case filters must be single text values.'], 400);
    }
    $statusFilter = trim($statusInput);
    $categoryFilter = trim($categoryInput);
    if (strlen($statusFilter) > 80 || strlen($categoryFilter) > 120) {
        apiRespond(['error' => 'A case filter is too long.'], 400);
    }

    $pdo = apiEnsureConnection();
    $mapping = dashboardMappings()['case'];
    $usesCallDetails = $mapping['table'] === 'call_incident_info_details'
        && $mapping['columns']['category'] === 'call_type_id'
        && $mapping['columns']['date'] === 'entry_time'
        && $mapping['columns']['status'] === 'status_id'
        && $mapping['columns']['emergency'] === 'call_type_id';
    $rows = $usesCallDetails
        ? apiLoadCallDetailCaseGroups($pdo, [$start, $end], $mapping, dashboardMappings()['callClassification'])
        : apiLoadMappedRows($pdo, 'case', ['date', 'category', 'status'], [$start, $end]);
    $classifiers = [
        'emergency' => apiConfiguredValues('DASHBOARD_CASE_EMERGENCY_VALUES') ?: ($usesCallDetails ? ['1'] : []),
        'nonEmergency' => apiConfiguredValues('DASHBOARD_CASE_NON_EMERGENCY_VALUES') ?: ($usesCallDetails ? ['2'] : []),
        'pending' => apiConfiguredValues('DASHBOARD_CASE_PENDING_VALUES') ?: ($usesCallDetails ? ['0', '1', '2', '3', '5'] : []),
        'completed' => apiConfiguredValues('DASHBOARD_CASE_COMPLETED_VALUES') ?: ($usesCallDetails ? ['4'] : []),
    ];
    $missingClassifiers = array_keys(array_filter($classifiers, static fn(array $values): bool => !$values));
    $availableCategories = [];
    $availableStatuses = [];
    foreach ($rows as $row) {
        $availableCategories[(string) $row['category']] = true;
        $availableStatuses[(string) $row['status']] = true;
    }
    $rows = array_values(array_filter($rows, static function (array $row) use ($statusFilter, $categoryFilter): bool {
        $matchesStatus = $statusFilter === 'All Statuses' || strcasecmp((string) $row['status'], $statusFilter) === 0;
        $matchesCategory = $categoryFilter === 'All Categories' || (string) $row['category'] === $categoryFilter;
        return $matchesStatus && $matchesCategory;
    }));

    $emergencyFieldAvailable = $mapping['columns']['emergency'] !== '';
    $totalCases = array_sum(array_map(static fn(array $row): int => (int) ($row['case_count'] ?? 1), $rows));
    $totals = ['total' => $totalCases, 'emergency' => null, 'nonEmergency' => null, 'pending' => null, 'completed' => null];
    if ($emergencyFieldAvailable) {
        if ($classifiers['emergency']) $totals['emergency'] = 0;
        if ($classifiers['nonEmergency']) $totals['nonEmergency'] = 0;
    }
    foreach (['emergency', 'nonEmergency', 'pending', 'completed'] as $key) {
        if (in_array($key, ['pending', 'completed'], true) && $classifiers[$key]) $totals[$key] = 0;
    }
    $categories = [];
    $emergencyCounts = ['Emergency' => 0, 'Non-Emergency' => 0];
    foreach ($rows as $row) {
        $category = (string) $row['category'];
        $status = (string) $row['status'];
        $caseCount = (int) ($row['case_count'] ?? 1);
        $categories[$category] = ($categories[$category] ?? 0) + $caseCount;
        if ($emergencyFieldAvailable && $classifiers['emergency'] && apiValueIn((string) ($row['emergency'] ?? ''), $classifiers['emergency'])) {
            $totals['emergency'] += $caseCount;
            $emergencyCounts['Emergency'] += $caseCount;
        } elseif ($emergencyFieldAvailable && $classifiers['nonEmergency'] && apiValueIn((string) ($row['emergency'] ?? ''), $classifiers['nonEmergency'])) {
            $totals['nonEmergency'] += $caseCount;
            $emergencyCounts['Non-Emergency'] += $caseCount;
        }
        if ($classifiers['pending'] && apiValueIn($status, $classifiers['pending'])) $totals['pending'] += $caseCount;
        if ($classifiers['completed'] && apiValueIn($status, $classifiers['completed'])) $totals['completed'] += $caseCount;
    }
    $missingOptional = [];
    foreach (['emergency'] as $field) {
        if ($mapping['columns'][$field] === '') $missingOptional[] = $field;
    }
    if (!$mapping['columns']['emergency']) {
        $emergencyCounts = [null, null];
    } elseif (!$classifiers['emergency'] || !$classifiers['nonEmergency']) {
        $emergencyCounts = [$totals['emergency'], $totals['nonEmergency']];
    }
    apiRespond([
        'panel' => 'cases',
        'database' => ['enabled' => true, 'connected' => true, 'latencyMs' => apiDatabaseLatency($pdo)],
        'totals' => $totals,
        'categories' => $categories,
        'availableCategories' => array_keys($availableCategories),
        'availableStatuses' => array_keys($availableStatuses),
        'emergencyRatio' => array_values($emergencyCounts),
        'missingClassifiers' => $missingClassifiers,
        'missingOptional' => $missingOptional,
        'empty' => !$rows,
    ]);
} catch (Throwable $exception) {
    apiHandleException($exception, 'Case analytics endpoint failed');
}
