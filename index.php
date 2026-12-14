<?php
declare(strict_types=1);

require __DIR__ . '/includes/header.php';
?>
<div class="global-report-filter">
    <div class="date-filter-controls">
        <div class="field"><label for="dashboard-date">REPORT DATE FOR ALL CARDS</label><input id="dashboard-date" type="date" value="<?= htmlspecialchars($today, ENT_QUOTES, 'UTF-8') ?>" required></div>
        <button class="apply-btn" type="button" id="apply-dashboard-date">Apply to All</button>
    </div>
    <section class="dashboard-summary" aria-label="Dashboard totals">
        <article class="summary-card summary-vehicles">
            <div class="summary-label">Total Vehicles <span>Configured fleet</span></div>
            <div class="summary-value" data-summary="vehicles" aria-live="polite">—</div>
        </article>
        <article class="summary-card summary-calls">
            <div class="summary-label">Total Calls <span>Selected report period</span></div>
            <div class="summary-value" data-summary="calls" aria-live="polite">—</div>
        </article>
        <article class="summary-card summary-cases">
            <div class="summary-label">Total Cases <span>Selected date and filters</span></div>
            <div class="summary-value" data-summary="cases" aria-live="polite">—</div>
        </article>
    </section>
</div>
<div class="dashboard-grid">
    <section class="panel" id="panel-call" aria-labelledby="call-title">
        <div class="panel-header">
            <h2 id="call-title">Call Flow</h2>
        </div>
        <div class="filters call-filters">
            <div class="field"><label>REPORT PERIOD</label><div class="period-switch" role="group" aria-label="Call report period"><button class="active" type="button" data-period="day">FTP (Per Day Data)</button><button type="button" data-period="month">MTP (Monthly Data)</button></div></div>
        </div>
        <div class="panel-message" id="call-message" role="status" hidden></div>
        <div class="kpis call-kpis">
            <div class="kpi"><div class="kpi-label">Total Incoming Calls</div><div class="kpi-value" data-kpi="incoming">—</div></div>
            <div class="kpi"><div class="kpi-label">Answered Calls</div><div class="kpi-value" data-kpi="answered">—</div></div>
            <div class="kpi"><div class="kpi-label">Missed Calls</div><div class="kpi-value" data-kpi="missed">—</div></div>
            <div class="kpi kpi-emergency"><div class="kpi-label">Emergency Calls</div><div class="kpi-value" data-kpi="emergency">—</div></div>
            <div class="kpi kpi-non-emergency"><div class="kpi-label">Non-Emergency Calls</div><div class="kpi-value" data-kpi="nonEmergency">—</div></div>
            <div class="kpi"><div class="kpi-label">Pending Calls</div><div class="kpi-value" data-kpi="pending">—</div></div>
            <div class="kpi"><div class="kpi-label">Completed Calls</div><div class="kpi-value" data-kpi="completed">—</div></div>
        </div>
        <div class="chart-card"><div class="chart-title" id="call-flow-title">Daily Call Flow</div><div class="chart-hint" id="call-flow-hint">Incoming vs handled calls across the day</div><div class="chart-wrap"><canvas id="call-flow-chart"></canvas><div class="chart-empty">Waiting for configured call data</div></div></div>
        <div class="split-charts">
            <div class="chart-card"><div class="chart-title">Answered vs Missed</div><div class="chart-wrap donut"><canvas id="call-outcome-chart"></canvas><div class="chart-empty">No data</div></div><div class="legend-note"><span><i class="legend-teal"></i>Answered</span><span><i class="legend-orange"></i>Missed</span></div></div>
            <div class="chart-card"><div class="chart-title" id="call-hourly-title">Hourly Call Distribution</div><div class="chart-wrap short"><canvas id="call-hourly-chart"></canvas><div class="chart-empty">No data</div></div></div>
        </div>
    </section>

    <section class="panel" id="panel-fleet" aria-labelledby="fleet-title">
        <div class="panel-header">
            <h2 id="fleet-title">Vehicle Assignment &amp; Fleet</h2>
        </div>
        <div class="tabs" role="tablist" aria-label="Filter vehicles">
            <button class="active" type="button" data-status="All Vehicles" role="tab" aria-selected="true">All Vehicles</button>
            <button type="button" data-status="Active" role="tab" aria-selected="false">Active</button>
            <button type="button" data-status="Inactive" role="tab" aria-selected="false">Inactive</button>
            <button type="button" data-status="In Case" role="tab" aria-selected="false">In Case</button>
            <button type="button" data-status="Off-road" role="tab" aria-selected="false">Off-road</button>
        </div>
        <div class="chart-hint fleet-date-note" id="fleet-date-note" role="status"></div>
        <div class="panel-message" id="fleet-message" role="status" hidden></div>
        <div class="kpis fleet-kpis">
            <div class="kpi"><div class="kpi-label" title="Configured total, not calculated from database rows or the daily report">Total Vehicles (configured)</div><div class="kpi-value" data-kpi="total">—</div></div>
            <div class="kpi"><div class="kpi-label">Bike Vehicles (current)</div><div class="kpi-value" data-kpi="bikes">—</div></div>
            <div class="kpi"><div class="kpi-label">Active (current)</div><div class="kpi-value" data-kpi="active">—</div></div>
            <div class="kpi"><div class="kpi-label">Inactive (current)</div><div class="kpi-value" data-kpi="inactive">—</div></div>
            <div class="kpi"><div class="kpi-label">In Case (current)</div><div class="kpi-value" data-kpi="inCase">—</div></div>
            <div class="kpi"><div class="kpi-label">Off-road (current)</div><div class="kpi-value" data-kpi="offRoad">—</div></div>
            <div class="kpi"><div class="kpi-label">Unknown Status (current)</div><div class="kpi-value" data-kpi="unknown">—</div></div>
        </div>
        <div class="split-charts">
            <div class="chart-card"><div class="chart-title">Current Vehicle Status Distribution</div><div class="chart-wrap donut"><canvas id="fleet-active-chart"></canvas><div class="chart-empty">No data</div></div><div class="legend-note"><span><i class="legend-teal"></i>Active</span><span><i class="legend-gray"></i>Inactive</span><span><i class="legend-orange"></i>In Case</span><span><i class="legend-red"></i>Off-road</span><span><i class="legend-purple"></i>Unknown</span></div></div>
            <div class="chart-card"><div class="chart-title">Daily On-road / Off-road</div><div class="availability" id="availability-bar"></div><div class="availability-legend" id="availability-legend"></div><div class="chart-hint availability-hint">Counts from the selected day's fleet report</div></div>
        </div>
        <div class="chart-card"><div class="chart-title">Daily Vehicle Type Snapshot</div><div class="chart-hint">Daily report categories; Base is not mapped to Bike or the configured total.</div><div class="chart-wrap short"><canvas id="fleet-type-chart"></canvas><div class="chart-empty">No daily snapshot</div></div></div>
        <div class="table-heading"><div class="chart-title">Current Vehicle Status</div><span class="table-count" id="vehicle-count">—</span></div>
        <div class="table-wrap">
            <table><thead><tr><th>VEHICLE #</th><th>TYPE</th><th>STATUS</th><th>ASSIGNED CASE</th><th>DRIVER</th></tr></thead>
                <tbody id="vehicle-table"><tr><td class="empty-state" colspan="5">Connect a configured database source to load vehicles.</td></tr></tbody>
            </table>
        </div>
    </section>

    <section class="panel" id="panel-cases" aria-labelledby="case-title">
        <div class="panel-header">
            <h2 id="case-title">Case Type Analytics</h2>
        </div>
        <div class="filters case-filters">
            <div class="field"><label for="case-category">CASE CATEGORY</label><select id="case-category" class="form-select"><option>All Categories</option></select></div>
            <button class="apply-btn" type="button" id="apply-case-filter">Apply</button>
        </div>
        <div class="panel-message" id="cases-message" role="status" hidden></div>
        <div class="kpis case-kpis">
            <div class="kpi"><div class="kpi-label">Total Cases</div><div class="kpi-value" data-kpi="total">—</div></div>
            <div class="kpi"><div class="kpi-label">Emergency Cases</div><div class="kpi-value" data-kpi="emergency">—</div></div>
            <div class="kpi"><div class="kpi-label">Non-Emergency Cases</div><div class="kpi-value" data-kpi="nonEmergency">—</div></div>
            <div class="kpi"><div class="kpi-label">Pending Cases</div><div class="kpi-value" data-kpi="pending">—</div></div>
            <div class="kpi"><div class="kpi-label">Completed Cases</div><div class="kpi-value" data-kpi="completed">—</div></div>
        </div>
        <div class="split-charts">
            <div class="chart-card"><div class="chart-title">Case Type Distribution</div><div class="chart-wrap donut"><canvas id="case-type-chart"></canvas><div class="chart-empty">No data</div></div></div>
            <div class="chart-card"><div class="chart-title">Emergency vs Non-Emergency</div><div class="chart-wrap donut"><canvas id="case-ratio-chart"></canvas><div class="chart-empty">No data</div></div></div>
        </div>
        <div class="chart-card"><div class="chart-title">Case Category Comparison</div><div class="chart-hint">Categories appear only when present in the mapped data</div><div class="chart-wrap tall"><canvas id="case-category-chart"></canvas><div class="chart-empty">No data</div></div></div>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
