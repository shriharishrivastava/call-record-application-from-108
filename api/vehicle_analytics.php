<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

try {
    $requestedStatus = $_GET['status'] ?? 'All Vehicles';
    $stateLabels = [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'inCase' => 'In Case',
        'offRoad' => 'Off-road',
        'unknown' => 'Unknown',
    ];
    $filterStates = [
        'Active' => 'active',
        'Inactive' => 'inactive',
        'In Case' => 'inCase',
        'Off' => 'inCase',
        'Off-road' => 'offRoad',
    ];
    if ($requestedStatus !== 'All Vehicles' && !isset($filterStates[$requestedStatus])) {
        apiRespond(['error' => 'Unsupported vehicle status filter.'], 400);
    }

    $pdo = apiEnsureConnection();
    $mapping = dashboardMappings()['fleet'];
    $selectedDate = $_GET['date'] ?? date('Y-m-d');
    if (!is_string($selectedDate)) {
        apiRespond(['error' => 'Select a valid vehicle report date in YYYY-MM-DD format.'], 400);
    }
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $selectedDate);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $selectedDate) {
        apiRespond(['error' => 'Select a valid vehicle report date in YYYY-MM-DD format.'], 400);
    }

    $dailyMapping = $mapping['daily_history'];
    $dailyTable = apiIdentifier($dailyMapping['table']);
    $dailyColumns = [];
    foreach ($dailyMapping['columns'] as $field => $column) {
        $dailyColumns[$field] = apiIdentifier($column);
    }
    $dailyMetadata = $pdo->prepare(
        'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema AND TABLE_NAME = :table'
    );
    $dailyMetadata->execute([
        'schema' => dashboardDatabaseConfig()['database'],
        'table' => $dailyMapping['table'],
    ]);
    $availableDailyColumns = $dailyMetadata->fetchAll(PDO::FETCH_COLUMN);
    if (!$availableDailyColumns) {
        apiRespond([
            'error' => 'The configured daily fleet history table was not found.',
            'database' => ['enabled' => true, 'connected' => true],
        ], 503);
    }
    $missingDailyColumns = array_values(array_diff(array_values($dailyMapping['columns']), $availableDailyColumns));
    if ($missingDailyColumns) {
        apiRespond([
            'error' => 'Configured daily fleet history columns were not found in the selected table.',
            'missingColumns' => $missingDailyColumns,
            'database' => ['enabled' => true, 'connected' => true],
        ], 503);
    }

    $dailyStatement = $pdo->prepare(
        'SELECT ' . $dailyColumns['date'] . ' AS snapshot_date,
                ' . $dailyColumns['on_road'] . ' AS on_road,
                ' . $dailyColumns['off_road'] . ' AS off_road,
                ' . $dailyColumns['type_108'] . ' AS type_108,
                ' . $dailyColumns['type_104'] . ' AS type_104,
                ' . $dailyColumns['base'] . ' AS base_count
         FROM ' . $dailyTable . '
         WHERE ' . $dailyColumns['date'] . ' = :selected_date
         LIMIT 1'
    );
    $dailyStatement->execute(['selected_date' => $selectedDate]);
    $dailyRow = $dailyStatement->fetch(PDO::FETCH_ASSOC) ?: null;
    $dailySnapshot = null;
    if ($dailyRow !== null) {
        $typeCounts = [
            'Type 108' => (int) $dailyRow['type_108'],
            'Type 104' => (int) $dailyRow['type_104'],
            'Base' => (int) $dailyRow['base_count'],
        ];
        $dailySnapshot = [
            'date' => (string) $dailyRow['snapshot_date'],
            'onRoad' => (int) $dailyRow['on_road'],
            'offRoad' => (int) $dailyRow['off_road'],
            'typeDistribution' => $typeCounts,
        ];
    }

    $dailyRangeStatement = $pdo->query(
        'SELECT MIN(' . $dailyColumns['date'] . ') AS first_date,
                MAX(' . $dailyColumns['date'] . ') AS last_date
         FROM ' . $dailyTable
    );
    $dailyHistoryRange = $dailyRangeStatement->fetch(PDO::FETCH_ASSOC);

    $required = ['number', 'type', 'status', 'active_flag'];
    $rows = apiLoadMappedRows($pdo, 'fleet', $required);
    $configuredTotal = filter_var($mapping['total_override'], FILTER_VALIDATE_INT);
    if ($configuredTotal === false || $configuredTotal < 0) {
        apiRespond([
            'error' => 'DASHBOARD_FLEET_TOTAL_OVERRIDE must be a non-negative integer.',
            'database' => ['enabled' => true, 'connected' => true],
        ], 503);
    }
    $stateValues = [
        'active' => apiConfiguredValues('DASHBOARD_FLEET_ACTIVE_VALUES') ?: ['1'],
        'inactive' => apiConfiguredValues('DASHBOARD_FLEET_INACTIVE_VALUES'),
        'inCase' => apiConfiguredValues('DASHBOARD_FLEET_IN_CASE_VALUES')
            ?: apiConfiguredValues('DASHBOARD_FLEET_OFF_VALUES')
            ?: ['2'],
        'offRoad' => apiConfiguredValues('DASHBOARD_FLEET_OFF_ROAD_VALUES') ?: ['3'],
    ];
    $offRoadReasonValues = apiConfiguredValues('DASHBOARD_FLEET_OFF_REASON_VALUES') ?: ['1', '2', '3', '4'];
    $stateByCode = [];
    foreach ($stateValues as $state => $values) {
        foreach ($values as $value) {
            $code = strtolower(trim($value));
            if (isset($stateByCode[$code])) {
                apiRespond([
                    'error' => 'Fleet status value mappings overlap. Configure distinct DASHBOARD_FLEET_*_VALUES.',
                    'database' => ['enabled' => true, 'connected' => true],
                ], 503);
            }
            $stateByCode[$code] = $state;
        }
    }
    $liveRowCount = count($rows);
    $counts = [
        'total' => $configuredTotal,
        'bikes' => 0,
        'active' => 0,
        'inactive' => 0,
        'inCase' => 0,
        'offRoad' => 0,
        'unknown' => 0,
    ];
    $distribution = [];
    $vehicles = [];

    foreach ($rows as $row) {
        $statusCode = (string) ($row['status'] ?? '');
        $statusReasonCode = (string) ($row['status_reason'] ?? '');
        $activeFlag = (string) ($row['active_flag'] ?? '');
        $state = apiValueIn($statusReasonCode, $offRoadReasonValues)
            ? 'offRoad'
            : ($stateByCode[strtolower(trim($statusCode))] ?? 'unknown');
        $rawTypeId = (string) ($row['type'] ?? '');
        $isBike = $rawTypeId !== '' && $rawTypeId === $mapping['bike_type_id'];
        $type = $rawTypeId === '' ? 'Unknown' : ($isBike ? 'Bike' : 'Type ID ' . $rawTypeId);
        $statusDetails = 'status: ' . ($statusCode === '' ? 'unknown' : $statusCode);
        if ($activeFlag !== '') $statusDetails .= ' · is_active: ' . $activeFlag;
        if ($statusReasonCode !== '') $statusDetails .= ' · reason: ' . $statusReasonCode;
        $counts[$state]++;
        if ($isBike) $counts['bikes']++;
        $distribution[$type] = ($distribution[$type] ?? 0) + 1;
        $vehicles[] = [
            'number' => (string) ($row['number'] ?? ''),
            'type' => $type,
            'status' => $stateLabels[$state],
            'statusDetails' => $statusDetails,
            'state' => $state,
            'assignedCase' => (string) ($row['assigned_case'] ?? ''),
            'driver' => (string) ($row['driver'] ?? ''),
        ];
    }

    $filtered = $requestedStatus === 'All Vehicles'
        ? $vehicles
        : array_values(array_filter($vehicles, static function (array $vehicle) use ($requestedStatus, $filterStates): bool {
            return $vehicle['state'] === $filterStates[$requestedStatus];
        }));
    $missingOptional = [];
    foreach (['assigned_case', 'driver'] as $field) {
        if ($mapping['columns'][$field] === '') $missingOptional[] = $field;
    }
    $missingOptional[] = 'vehicle type names for other IDs (only vehicle_type_id is present in m_vehicle)';

    apiRespond([
        'panel' => 'fleet',
        'database' => ['enabled' => true, 'connected' => true, 'latencyMs' => apiDatabaseLatency($pdo)],
        'selectedDate' => $selectedDate,
        'dailyHistoryRange' => [
            'firstDate' => $dailyHistoryRange['first_date'],
            'lastDate' => $dailyHistoryRange['last_date'],
        ],
        'dailySnapshot' => $dailySnapshot,
        'totals' => $counts,
        'liveData' => ['vehicleRows' => $liveRowCount],
        'statusDistribution' => [
            'Active' => $counts['active'],
            'Inactive' => $counts['inactive'],
            'In Case' => $counts['inCase'],
            'Off-road' => $counts['offRoad'],
            'Unknown' => $counts['unknown'],
        ],
        'availability' => [
            'active' => $counts['active'],
            'inactive' => $counts['inactive'],
            'inCase' => $counts['inCase'],
            'offRoad' => $counts['offRoad'],
            'unknown' => $counts['unknown'],
            'total' => $liveRowCount,
        ],
        'assignmentDistribution' => $distribution,
        'vehicles' => $filtered,
        'missingOptional' => $missingOptional,
        'empty' => !$filtered,
    ]);
} catch (Throwable $exception) {
    apiHandleException($exception, 'Vehicle analytics endpoint failed');
}
