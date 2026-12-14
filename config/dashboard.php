<?php
declare(strict_types=1);

function dashboardSourceMap(string $prefix, array $fields): array
{
    $mapping = ['table' => getenv($prefix . '_TABLE') ?: '', 'columns' => []];
    foreach ($fields as $field) {
        $mapping['columns'][$field] = getenv($prefix . '_' . strtoupper($field) . '_COLUMN') ?: '';
    }
    return $mapping;
}

function dashboardMappings(): array
{
    $call = dashboardSourceMap('DASHBOARD_CALL', ['id', 'date', 'status', 'type', 'handled', 'completed']);
    $callDefaults = [
        'table' => 'call_incident_info',
        'id' => 'callid',
        'date' => 'call_time',
        'status' => 'status',
        'type' => 'service_id',
        'handled' => 'status',
        'completed' => 'call_end_time',
    ];
    foreach ($callDefaults as $field => $default) {
        if ($field === 'table') {
            $call['table'] = $call['table'] ?: $default;
        } else {
            $call['columns'][$field] = $call['columns'][$field] ?: $default;
        }
    }

    $fleet = dashboardSourceMap('DASHBOARD_FLEET', [
        'number', 'type', 'status', 'active_flag', 'status_reason', 'assigned_case', 'driver',
    ]);
    $fleetDefaults = [
        'table' => 'm_vehicle',
        'number' => 'vehicle_no',
        'type' => 'vehicle_type_id',
        'status' => 'status',
        'active_flag' => 'is_active',
        'status_reason' => 'status_reason_code',
    ];
    foreach ($fleetDefaults as $field => $default) {
        if ($field === 'table') {
            $fleet['table'] = $fleet['table'] ?: $default;
        } else {
            $fleet['columns'][$field] = $fleet['columns'][$field] ?: $default;
        }
    }
    $fleet['bike_type_id'] = getenv('DASHBOARD_FLEET_BIKE_TYPE_ID') ?: '420';
    $fleetTotalOverride = getenv('DASHBOARD_FLEET_TOTAL_OVERRIDE');
    $fleet['total_override'] = $fleetTotalOverride === false || trim($fleetTotalOverride) === ''
        ? '1094'
        : trim($fleetTotalOverride);
    $fleet['daily_history'] = [
        'table' => getenv('DASHBOARD_FLEET_DAILY_TABLE') ?: 'rpt_vehicle_count_history_onroad',
        'columns' => [
            'date' => getenv('DASHBOARD_FLEET_DAILY_DATE_COLUMN') ?: 'Date',
            'on_road' => getenv('DASHBOARD_FLEET_DAILY_ONROAD_COLUMN') ?: 'vehicle_onroad',
            'off_road' => getenv('DASHBOARD_FLEET_DAILY_OFFROAD_COLUMN') ?: 'vehicle_offroad',
            'type_108' => getenv('DASHBOARD_FLEET_DAILY_TYPE_108_COLUMN') ?: '108_vehicle_count',
            'type_104' => getenv('DASHBOARD_FLEET_DAILY_TYPE_104_COLUMN') ?: '104_vehicle_count',
            'base' => getenv('DASHBOARD_FLEET_DAILY_BASE_COLUMN') ?: 'base_vehicle_count',
        ],
    ];

    $case = dashboardSourceMap('DASHBOARD_CASE', ['date', 'category', 'status', 'emergency']);
    $caseDefaults = [
        'table' => 'call_incident_info_details',
        'date' => 'entry_time',
        'category' => 'call_type_id',
        'status' => 'status_id',
        'emergency' => 'call_type_id',
    ];
    foreach ($caseDefaults as $field => $default) {
        if ($field === 'table') {
            $case['table'] = $case['table'] ?: $default;
        } else {
            $case['columns'][$field] = $case['columns'][$field] ?: $default;
        }
    }

    return [
        'call' => $call,
        'callClassification' => [
            'details_table' => getenv('DASHBOARD_CALL_DETAILS_TABLE') ?: 'call_incident_info_details',
            'details_call_id' => getenv('DASHBOARD_CALL_DETAILS_ID_COLUMN') ?: 'callid',
            'details_type_id' => getenv('DASHBOARD_CALL_DETAILS_TYPE_COLUMN') ?: 'call_type_id',
            'lookup_table' => getenv('DASHBOARD_CALL_TYPE_LOOKUP_TABLE') ?: 'm_call_type',
            'lookup_id' => getenv('DASHBOARD_CALL_TYPE_LOOKUP_ID_COLUMN') ?: 'call_type_id',
            'lookup_name' => getenv('DASHBOARD_CALL_TYPE_LOOKUP_NAME_COLUMN') ?: 'call_type_name',
        ],
        'fleet' => $fleet,
        'case' => $case,
    ];
}
