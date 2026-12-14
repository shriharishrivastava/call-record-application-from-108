<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Strict',
    ]);
    session_start();
}

$databaseEnabled = dashboardDatabaseEnabled();
$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#EAF3FF">
    <title>Emergency Response Management Dashboard</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
    <link href="assets/css/dashboard.css" rel="stylesheet">
</head>
<body data-db-enabled="<?= $databaseEnabled ? 'true' : 'false' ?>" data-today="<?= htmlspecialchars($today, ENT_QUOTES, 'UTF-8') ?>">
<details class="dashboard-tools">
    <summary aria-label="Dashboard tools" title="Dashboard tools"><i class="fa-solid fa-sliders"></i></summary>
    <div class="dashboard-tools-menu">
        <div class="connection" id="database-status" role="status">
            <i class="fa-solid fa-shield-halved"></i>
            <span class="connection-dot"></span>
            <span id="database-status-text"><?= $databaseEnabled ? 'DATABASE CONNECTING' : 'DATABASE CONNECTION DISABLED' ?></span>
            <span class="latency" id="database-latency"></span>
        </div>
        <label class="auto-refresh-label" for="auto-refresh">Auto refresh</label>
        <select id="auto-refresh" class="form-select form-select-sm" aria-label="Auto refresh interval">
            <option value="0">Off</option><option value="30">30 sec</option><option value="60">1 min</option><option value="300">5 min</option>
        </select>
        <button class="toolbar-button" type="button" id="refresh-dashboard"><i class="fa-solid fa-rotate"></i><span>Refresh</span></button>
        <button class="toolbar-button" type="button" id="export-dashboard"><i class="fa-solid fa-download"></i><span>Export CSV</span></button>
        <button class="toolbar-button" type="button" id="print-dashboard"><i class="fa-solid fa-print"></i><span>Print</span></button>
        <button class="toolbar-button" type="button" id="fullscreen-dashboard"><i class="fa-solid fa-expand"></i><span>Fullscreen</span></button>
        <button class="toolbar-button setup-button" type="button" data-bs-toggle="modal" data-bs-target="#databaseSetupModal"><i class="fa-solid fa-database"></i><span>Connection setup</span></button>
    </div>
</details>
<div class="modal fade" id="databaseSetupModal" tabindex="-1" aria-labelledby="databaseSetupTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content setup-modal">
            <div class="modal-header">
                <div><div class="eyebrow">SERVER-SIDE CONFIGURATION</div><h2 class="modal-title" id="databaseSetupTitle">Database connection option</h2></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="setup-state"><i class="fa-solid fa-circle-info"></i><span id="setup-state-text"><?= $databaseEnabled ? 'Connection is enabled in the server environment. Refresh to test configured endpoints.' : 'Connection is disabled. No database connection is attempted.' ?></span></div>
                <p>Configure the database credentials and actual table/column mappings in the Apache/PHP server environment. The dashboard never sends credentials to the browser.</p>
                <p>Start from <code>.env.example</code>. Inspect <code>INFORMATION_SCHEMA</code> first, then set the table and column mappings. Enable live access only after mapping review.</p>
                <div class="setup-note"><i class="fa-solid fa-lock"></i><span>Use a read-only database account. Do not put passwords in JavaScript, URLs, or a public web directory.</span></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-teal" data-bs-dismiss="modal">Got it</button></div>
        </div>
    </div>
</div>
<main class="dashboard-main">
