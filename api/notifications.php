<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

if (!dashboardDatabaseEnabled()) {
    apiRespond([
        'count' => null,
        'items' => [],
        'configured' => false,
        'database' => ['enabled' => false, 'connected' => false],
        'message' => 'Notifications are unavailable until a live data source is configured.',
    ]);
}

try {
    $pdo = getDashboardPdo();
    apiRespond([
        'count' => null,
        'items' => [],
        'configured' => false,
        'database' => ['enabled' => true, 'connected' => true, 'latencyMs' => apiDatabaseLatency($pdo)],
        'message' => 'No notification source is configured in the database mapping.',
    ]);
} catch (Throwable $exception) {
    apiHandleException($exception, 'Notifications endpoint failed');
}
