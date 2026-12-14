<?php
declare(strict_types=1);

function dashboardDatabaseEnabled(): bool
{
    return filter_var(getenv('DASHBOARD_DB_ENABLED') ?: 'true', FILTER_VALIDATE_BOOLEAN);
}

function dashboardDatabaseConfig(): array
{
    return [
        'host' => getenv('DB_HOST') ?: '192.168.70.22',
        'port' => getenv('DB_PORT') ?: '3306',
        'database' => getenv('DB_DATABASE') ?: 'emri',
        'username' => getenv('DB_USERNAME') ?: 'emri',
        'password' => getenv('DB_PASSWORD') ?: '',
    ];
}

function getDashboardPdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!dashboardDatabaseEnabled()) {
        throw new RuntimeException('Database connection is disabled. Configure the server environment and enable it when ready.');
    }

    $config = dashboardDatabaseConfig();
    foreach (['host', 'database', 'username', 'password'] as $required) {
        if ($config[$required] === '') {
            throw new RuntimeException("Database setup is incomplete: {$required} is not configured.");
        }
    }

    try {
        $pdo = new PDO(
            sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $config['host'],
                $config['port'],
                $config['database']
            ),
            $config['username'],
            $config['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]
        );
    } catch (PDOException $exception) {
        error_log('Dashboard database connection failed: ' . $exception->getMessage());
        throw new RuntimeException('Database connection failed. Check the server-side connection settings.', 0, $exception);
    }

    return $pdo;
}
