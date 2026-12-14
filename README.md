# Emergency Response Management Dashboard

Responsive PHP 8+ dashboard with independent call, fleet, and case panels. Each panel has its own JSON endpoint and only shows data from explicitly configured tables and columns. No sample records or database schema are created by this project.

## Database connection and source mapping

The fleet panel is mapped to the supplied `m_vehicle` schema. The application opens read-only queries by default using server-side settings; set `DASHBOARD_DB_ENABLED=false` to disable all dashboard database connections. The password must be supplied as the `DB_PASSWORD` server environment variable and is never returned to the browser.

1. Provide `DB_PASSWORD` to Apache/PHP through the server environment. `.env.example` is a reference template; it is not automatically loaded by PHP.
2. The current fleet source defaults to `m_vehicle`, using `vehicle_no`, `vehicle_type_id`, `status`, `is_active`, and `status_reason_code`. The table name and column mappings can be overridden with the `DASHBOARD_FLEET_*` variables.
3. Use a read-only database account where available. Application queries are SELECT-only.
4. Fleet status codes use `m_vehicle.status`: `1` active, `2` in case, and `3` off-road. `status_reason_code` values `1`, `2`, `3`, and `4` also classify a vehicle as off-road (Break Down, Maintenance Service, Accident, or Manpower) and take precedence over `status`; configure them with `DASHBOARD_FLEET_OFF_REASON_VALUES`. Other status values are unknown unless explicitly configured through `DASHBOARD_FLEET_*_VALUES`. `is_active` remains a separate field and is not used for the displayed status.
5. Daily fleet snapshots default to `rpt_vehicle_count_history_onroad`, which has one record per available date. `DASHBOARD_FLEET_DAILY_*` variables map its date, on-road, off-road, Type 108, Type 104, and Base columns. The Total Vehicles KPI is configured separately with `DASHBOARD_FLEET_TOTAL_OVERRIDE` (default `1094`); it is not calculated from database rows or daily report values. The report does not map Base to `vehicle_type_id` 420, so Bikes remains a current live count.
6. The call panel defaults to `call_incident_info`. The Cases panel defaults to `call_incident_info_details` using `entry_time`, `call_type_id`, and `status_id`; it joins `m_call_type` for category names and groups distinct call IDs in the database. Emergency/non-emergency categories use call type IDs 1 and 2. For the supplied `m_call_status` mapping, non-closed statuses `0,1,2,3,5` count as Pending, and status `4` (`Case Closed`) counts as Completed. Override these with `DASHBOARD_CASE_PENDING_VALUES` and `DASHBOARD_CASE_COMPLETED_VALUES` if needed.

Keep credentials outside the web root and never add passwords to HTML, JavaScript, URLs, source control, or browser-visible configuration. Environment variables must be made available to PHP-FPM/Apache using the host's supported mechanism; restart the server after changing them.

### Mapping semantics

- **Calls (`call_incident_info`):** `call_time` supplies the date/hour, `status` supplies call state, `service_id` remains available as the source type, and `call_end_time` determines completed calls. The observed `ANSWERED`, `ABANDONED`, and `RINGING` statuses map to answered, missed, and pending respectively; answered calls are used for the handled trend. Emergency/non-emergency totals join `call_incident_info_details.call_type_id` to `m_call_type.call_type_id` and classify the lookup labels `Emergency Call` and `Non Emergency Call`.
- **Fleet (`m_vehicle`):** `vehicle_no` identifies the vehicle; `vehicle_type_id` 420 is labeled Bike and counted separately from current rows (override with `DASHBOARD_FLEET_BIKE_TYPE_ID`). Total Vehicles is the configured value from `DASHBOARD_FLEET_TOTAL_OVERRIDE` (default `1094`), not a live row or report count. Daily on-road/off-road and Type 108/104/Base counts come from the selected snapshot; the report does not contain `status` codes or `vehicle_type_id`, so status KPIs, bike count, and vehicle table remain live/current. The displayed current status uses `status`: `1` active, `2` in case, and `3` off-road; `status_reason_code` 1–4 overrides this to off-road. The supplied table has no driver or assigned-case columns, so those cells show unavailable values.
- **Cases:** by default, records are grouped in the database from `call_incident_info_details` by call type and `status_id` for the selected `entry_time` date range. Call IDs are counted distinctly, and call type labels come from `m_call_type`. Emergency/non-emergency use call type IDs 1 and 2. Pending includes default/unmapped status 0 and open workflow statuses 1, 2, 3, and 5; Completed is status 4 (`Case Closed`). Status mappings can be overridden with `DASHBOARD_CASE_PENDING_VALUES` and `DASHBOARD_CASE_COMPLETED_VALUES`. The case source can still be overridden with `DASHBOARD_CASE_*` variables.

The APIs validate configured table and column names against `INFORMATION_SCHEMA.COLUMNS`. SQL values use PDO prepared statements; identifiers are validated and quoted. Date inputs are strictly validated. Raw-row API queries enforce a 10,000-row cap; Call MTP uses database-side daily aggregation instead.

In Call Flow, FTP shows the selected date by hour. MTP treats the selected date as a month selector and shows monthly KPI totals with daily chart points for every day in that calendar month. Monthly call data is aggregated in MySQL before it is returned, so it is not limited by the raw-row cap.

The dashboard summary beside the shared date filter shows incoming calls for the selected call period, the configured fleet total, and cases matching the selected date and case filters. Applying the shared report date refreshes all three totals.

## Run locally

Requirements: PHP 8+, `pdo_mysql`, and an Apache/PHP setup such as XAMPP. Bootstrap, Font Awesome, jQuery, Chart.js, and web fonts are loaded from their public CDNs.

From the project directory:

```powershell
php -S 127.0.0.1:8000
```

Open `http://127.0.0.1:8000/`. Configure `DB_PASSWORD` in the environment inherited by the PHP server before running. The dashboard will show a connection error if server credentials are missing or invalid; it does not show fabricated data.

For Apache, place the project under the document root, keep `config/` inaccessible (the included `config/.htaccess` denies direct requests), and configure environment values in the virtual host/service configuration rather than a public `.env` file.

## API endpoints

- `api/call_analytics.php` — daily/monthly call totals and chart data.
- `api/vehicle_analytics.php` — fleet statistics, status-filtered vehicles, and distribution.
- `api/case_analytics.php` — date/status/category-filtered case metrics.
- `api/notifications.php` — reports that no notification source is configured until a real source is mapped.

The interface includes one shared report-date filter for all panels, panel-specific status/category controls, loading/error/empty states, refresh and configurable auto-refresh, CSV export of loaded data, print styling, fullscreen, and a live local clock. Notification counts remain unavailable until an actual notification source is identified and mapped.
