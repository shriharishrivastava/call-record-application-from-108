<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/dashboard.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function apiRespond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function apiHandleException(Throwable $exception, string $context): void
{
    error_log($context . ': ' . $exception->getMessage());
    if ($exception instanceof PDOException) {
        apiRespond(['error' => 'The database query failed. Check the server log and configured schema mapping.'], 503);
    }
    apiRespond(['error' => $exception->getMessage()], 500);
}

function apiDateRange(): array
{
    $date = $_GET['date'] ?? date('Y-m-d');
    if (!is_string($date)) {
        apiRespond(['error' => 'Select a valid date in YYYY-MM-DD format.'], 400);
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsed || $parsed->format('Y-m-d') !== $date) {
        apiRespond(['error' => 'Select a valid date in YYYY-MM-DD format.'], 400);
    }

    $period = $_GET['period'] ?? 'day';
    if (!is_string($period) || !in_array($period, ['day', 'month'], true)) {
        apiRespond(['error' => 'Unsupported report period.'], 400);
    }

    $start = $period === 'month' ? $parsed->modify('first day of this month') : $parsed;
    $end = $period === 'month' ? $start->modify('+1 month') : $start->modify('+1 day');
    return [$start->format('Y-m-d 00:00:00'), $end->format('Y-m-d 00:00:00'), $period];
}

function apiIdentifier(string $identifier): string
{
    if (!preg_match('/^[A-Za-z0-9_][A-Za-z0-9_$]*$/', $identifier)) {
        apiRespond(['error' => 'A configured table or column name is invalid. Use names verified from INFORMATION_SCHEMA.'], 503);
    }
    return '`' . $identifier . '`';
}

function apiEnsureConnection(): PDO
{
    if (!dashboardDatabaseEnabled()) {
        apiRespond([
            'error' => 'Database connection is currently disabled. Configure server-side environment variables and enable it to load live data.',
            'database' => ['enabled' => false, 'connected' => false],
        ], 503);
    }
    return getDashboardPdo();
}

function apiLoadMappedRows(PDO $pdo, string $kind, array $requiredFields, ?array $range = null, array $filters = []): array
{
    $mappings = dashboardMappings();
    $mapping = $mappings[$kind] ?? null;
    if (!$mapping || $mapping['table'] === '') {
        apiRespond([
            'error' => "No {$kind} table is configured. Map it using the matching DASHBOARD_*_TABLE environment variable.",
            'database' => ['enabled' => true, 'connected' => true],
        ], 503);
    }

    $missing = [];
    foreach ($requiredFields as $field) {
        if (($mapping['columns'][$field] ?? '') === '') {
            $missing[] = $field;
        }
    }
    if ($missing) {
        apiRespond([
            'error' => 'Required source columns are not mapped: ' . implode(', ', $missing) . '.',
            'missingFields' => $missing,
            'database' => ['enabled' => true, 'connected' => true],
        ], 503);
    }

    $table = apiIdentifier($mapping['table']);
    $columnNames = array_values(array_unique(array_filter($mapping['columns'])));
    $columnMap = [];
    foreach ($columnNames as $column) {
        $columnMap[$column] = apiIdentifier($column);
    }

    $metadata = $pdo->prepare(
        'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema AND TABLE_NAME = :table'
    );
    $metadata->execute([
        'schema' => dashboardDatabaseConfig()['database'],
        'table' => $mapping['table'],
    ]);
    $availableColumns = $metadata->fetchAll(PDO::FETCH_COLUMN);
    if (!$availableColumns) {
        apiRespond([
            'error' => "Configured {$kind} table was not found in the selected database.",
            'database' => ['enabled' => true, 'connected' => true],
        ], 503);
    }

    $missingColumns = array_values(array_diff($columnNames, $availableColumns));
    if ($missingColumns) {
        apiRespond([
            'error' => 'Configured columns were not found in the selected table.',
            'missingColumns' => $missingColumns,
            'database' => ['enabled' => true, 'connected' => true],
        ], 503);
    }

    $selects = [];
    foreach ($mapping['columns'] as $field => $column) {
        if ($column !== '') {
            $selects[] = $columnMap[$column] . ' AS `' . $field . '`';
        }
    }

    $where = [];
    $parameters = [];
    if ($range !== null) {
        $where[] = $columnMap[$mapping['columns']['date']] . ' >= :range_start';
        $where[] = $columnMap[$mapping['columns']['date']] . ' < :range_end';
        $parameters['range_start'] = $range[0];
        $parameters['range_end'] = $range[1];
    }
    foreach ($filters as $field => $value) {
        if ($value !== null && isset($mapping['columns'][$field]) && $mapping['columns'][$field] !== '') {
            $where[] = $columnMap[$mapping['columns'][$field]] . ' = :filter_' . $field;
            $parameters['filter_' . $field] = $value;
        }
    }

    $sql = 'SELECT ' . implode(', ', $selects) . ' FROM ' . $table;
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' LIMIT 10001';
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $rows = $statement->fetchAll();
    if (count($rows) > 10000) {
        apiRespond([
            'error' => 'This report exceeds the 10,000-row safety limit. Narrow the date range or configure server-side aggregation.',
            'database' => ['enabled' => true, 'connected' => true],
        ], 413);
    }

    return $rows;
}

function apiConfiguredValues(string $key): array
{
    $value = getenv($key) ?: '';
    return array_values(array_filter(array_map('trim', explode(',', $value)), static fn(string $item): bool => $item !== ''));
}

function apiValueIn(string $value, array $values): bool
{
    foreach ($values as $candidate) {
        if (strtolower(trim($value)) === strtolower(trim($candidate))) {
            return true;
        }
    }
    return false;
}

function apiColumnType(PDO $pdo, string $kind, string $field): ?string
{
    $mapping = dashboardMappings()[$kind] ?? null;
    if (!$mapping || empty($mapping['table']) || empty($mapping['columns'][$field])) {
        return null;
    }
    $statement = $pdo->prepare(
        'SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema AND TABLE_NAME = :table AND COLUMN_NAME = :column'
    );
    $statement->execute([
        'schema' => dashboardDatabaseConfig()['database'],
        'table' => $mapping['table'],
        'column' => $mapping['columns'][$field],
    ]);
    $type = $statement->fetchColumn();
    return $type === false ? null : strtolower((string) $type);
}

function apiDateTimeHour(mixed $value): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    try {
        return (int) (new DateTimeImmutable((string) $value))->format('G');
    } catch (Throwable) {
        return null;
    }
}

function apiDatabaseLatency(PDO $pdo): float
{
    $start = hrtime(true);
    $pdo->query('SELECT 1');
    return round((hrtime(true) - $start) / 1_000_000, 1);
}

function apiLoadCallDetailCaseGroups(PDO $pdo, array $range, array $mapping, array $classification): array
{
    $detailsColumns = array_unique([
        $classification['details_call_id'],
        $mapping['columns']['date'],
        $mapping['columns']['category'],
        $mapping['columns']['status'],
        $mapping['columns']['emergency'],
    ]);
    $lookupColumns = array_unique([
        $classification['lookup_id'],
        $classification['lookup_name'],
    ]);
    foreach (array_merge(
        [$mapping['table'], $classification['lookup_table']],
        $detailsColumns,
        $lookupColumns
    ) as $identifier) {
        apiIdentifier($identifier);
    }

    $metadata = $pdo->prepare(
        'SELECT TABLE_NAME, COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND ((TABLE_NAME = :details_table AND COLUMN_NAME IN (:details_call_id, :date_column, :category_column, :status_column, :emergency_column))
             OR (TABLE_NAME = :lookup_table AND COLUMN_NAME IN (:lookup_id, :lookup_name)))'
    );
    $metadata->execute([
        'schema' => dashboardDatabaseConfig()['database'],
        'details_table' => $mapping['table'],
        'details_call_id' => $classification['details_call_id'],
        'date_column' => $mapping['columns']['date'],
        'category_column' => $mapping['columns']['category'],
        'status_column' => $mapping['columns']['status'],
        'emergency_column' => $mapping['columns']['emergency'],
        'lookup_table' => $classification['lookup_table'],
        'lookup_id' => $classification['lookup_id'],
        'lookup_name' => $classification['lookup_name'],
    ]);
    $availableColumns = [];
    foreach ($metadata->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $availableColumns[$row['TABLE_NAME']][$row['COLUMN_NAME']] = true;
    }
    $missingColumns = [];
    foreach ([
        $mapping['table'] => $detailsColumns,
        $classification['lookup_table'] => $lookupColumns,
    ] as $table => $columns) {
        foreach ($columns as $column) {
            if (empty($availableColumns[$table][$column])) {
                $missingColumns[] = $table . '.' . $column;
            }
        }
    }
    if ($missingColumns) {
        apiRespond([
            'error' => 'Configured call detail or lookup columns were not found in the selected database.',
            'missingColumns' => $missingColumns,
            'database' => ['enabled' => true, 'connected' => true],
        ], 503);
    }

    $query = 'SELECT d.' . apiIdentifier($mapping['columns']['category']) . ' AS category_id,
                     COALESCE(NULLIF(TRIM(t.' . apiIdentifier($classification['lookup_name']) . "), ''), 'Unknown / Not Configured') AS category,
                     d." . apiIdentifier($mapping['columns']['status']) . ' AS status,
                     d.' . apiIdentifier($mapping['columns']['emergency']) . ' AS emergency,
                     COUNT(DISTINCT d.' . apiIdentifier($classification['details_call_id']) . ') AS case_count
              FROM ' . apiIdentifier($mapping['table']) . ' d
              LEFT JOIN ' . apiIdentifier($classification['lookup_table']) . ' t
                ON t.' . apiIdentifier($classification['lookup_id']) . ' = d.' . apiIdentifier($mapping['columns']['category']) . '
              WHERE d.' . apiIdentifier($mapping['columns']['date']) . ' >= :range_start
                AND d.' . apiIdentifier($mapping['columns']['date']) . ' < :range_end
              GROUP BY d.' . apiIdentifier($mapping['columns']['category']) . ',
                       t.' . apiIdentifier($classification['lookup_name']) . ',
                       d.' . apiIdentifier($mapping['columns']['status']) . ',
                       d.' . apiIdentifier($mapping['columns']['emergency']) . '
              ORDER BY d.' . apiIdentifier($mapping['columns']['category']) . ',
                       d.' . apiIdentifier($mapping['columns']['status']);

    $statement = $pdo->prepare($query);
    $statement->execute([
        'range_start' => $range[0],
        'range_end' => $range[1],
    ]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}
