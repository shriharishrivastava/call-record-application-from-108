(() => {
    'use strict';

    const charts = {};
    const latestData = {};
    const requestSequence = {};
    const summaryMetrics = {call: 'calls', fleet: 'vehicles', cases: 'cases'};
    const palette = ['#087bfa', '#6429e8', '#00bfae', '#10c982', '#f43f5e', '#ff9d16', '#268fef'];
    const chartBase = {
        responsive: true,
        maintainAspectRatio: false,
        animation: {duration: 500},
        plugins: {
            legend: {display: false},
            tooltip: {backgroundColor: '#101b42', padding: 9, titleFont: {family: 'DM Sans'}, bodyFont: {family: 'DM Sans'}}
        },
        scales: {
            x: {grid: {display: false}, border: {display: false}, ticks: {color: '#64748b', font: {size: 9}, maxRotation: 0}},
            y: {beginAtZero: true, grid: {color: '#eaf1fb'}, border: {display: false}, ticks: {color: '#64748b', font: {size: 9}, precision: 0}}
        }
    };

    function updateClock() {
        const now = new Date();
        const date = new Intl.DateTimeFormat('en-US', {weekday: 'long', month: 'short', day: '2-digit', year: 'numeric'}).format(now);
        const time = new Intl.DateTimeFormat('en-GB', {hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false}).format(now);
        $('#live-clock').text(`${date} | ${time}`);
    }

    function setDatabaseStatus(database, message) {
        const $status = $('#database-status');
        $status.removeClass('connected error');
        if (database && database.connected) {
            $status.addClass('connected');
            $('#database-status-text').text('DATABASE CONNECTED');
            if (Number.isFinite(Number(database.latencyMs))) {
                $('#database-latency').text(`(${database.latencyMs}ms latency)`);
            }
            $('#setup-state-text').text('The server reports a live database connection.');
            return;
        }
        $('#database-latency').text('');
        if (database && database.enabled === false) {
            $('#database-status-text').text('DATABASE CONNECTION DISABLED');
            $('#setup-state-text').text('Connection is disabled. No database connection is attempted.');
        } else if (message) {
            $status.addClass('error');
            $('#database-status-text').text('DATABASE STATUS UNAVAILABLE');
            $('#setup-state-text').text(message);
        } else {
            $('#database-status-text').text('CONNECTION NOT VERIFIED');
        }
    }

    function setPanelMessage(panel, message, kind) {
        const $message = $(`#${panel}-message`);
        $message.text(message || '').toggle(Boolean(message));
        $message.toggleClass('message-error', kind === 'error');
    }

    function setLoading(panel, loading) {
        $(`#panel-${panel}`).toggleClass('is-loading', loading);
    }

    function clearPanelValues(panel) {
        $(`#panel-${panel} [data-kpi]`).text('—');
    }

    function setKpis(panel, values) {
        Object.entries(values || {}).forEach(([key, value]) => {
            const displayValue = value === null || value === undefined ? '—' : Number(value).toLocaleString();
            $(`#panel-${panel} [data-kpi="${key}"]`).text(displayValue);
        });
    }

    function setDashboardSummary(panel, value) {
        const metric = summaryMetrics[panel];
        if (!metric) return;
        const count = Number(value);
        const displayValue = value === null || value === undefined || !Number.isFinite(count)
            ? '—'
            : count.toLocaleString();
        $(`[data-summary="${metric}"]`).text(displayValue);
    }

    function destroyChart(id) {
        if (charts[id]) {
            charts[id].destroy();
            delete charts[id];
        }
        const canvas = document.getElementById(id);
        if (canvas) $(canvas).closest('.chart-wrap').removeClass('has-chart');
    }

    function clearPanelCharts(panel) {
        const chartIds = {
            call: ['call-flow-chart', 'call-outcome-chart', 'call-hourly-chart'],
            fleet: ['fleet-active-chart', 'fleet-type-chart'],
            cases: ['case-type-chart', 'case-ratio-chart', 'case-category-chart']
        };
        (chartIds[panel] || []).forEach(destroyChart);
        if (panel === 'fleet') {
            $('#availability-bar, #availability-legend').empty();
            $('#vehicle-table').html('<tr><td class="empty-state" colspan="5">Vehicle data is unavailable.</td></tr>');
            $('#vehicle-count').text('—');
        }
    }

    function renderChart(id, config) {
        destroyChart(id);
        const canvas = document.getElementById(id);
        if (!canvas) return;
        charts[id] = new Chart(canvas, config);
        $(canvas).closest('.chart-wrap').addClass('has-chart');
    }

    function renderDoughnut(id, values, labels, colors, pie) {
        if (!values || values.some(value => value === null || value === undefined)) {
            destroyChart(id);
            return;
        }
        renderChart(id, {
            type: pie ? 'pie' : 'doughnut',
            data: {labels, datasets: [{data: values, backgroundColor: colors, borderWidth: 0, hoverOffset: 4}]},
            options: {
                responsive: true, maintainAspectRatio: false, cutout: pie ? 0 : '69%',
                plugins: {legend: {display: false}, tooltip: chartBase.plugins.tooltip}
            }
        });
    }

    function requestPanel(panel, endpoint, data) {
        const requestId = (requestSequence[panel] || 0) + 1;
        requestSequence[panel] = requestId;
        setPanelMessage(panel, '');
        setLoading(panel, true);
        return $.ajax({
            url: endpoint,
            method: 'GET',
            data,
            dataType: 'json',
            cache: false,
            timeout: 12000
        }).done(payload => {
            if (requestSequence[panel] !== requestId) return;
            latestData[panel] = payload;
            const totals = payload.totals || {};
            setDashboardSummary(panel, panel === 'call' ? totals.incoming : totals.total);
            setDatabaseStatus(payload.database);
        }).fail(xhr => {
            if (requestSequence[panel] !== requestId) return;
            const response = xhr.responseJSON || {};
            delete latestData[panel];
            setDashboardSummary(panel, null);
            clearPanelValues(panel);
            clearPanelCharts(panel);
            setPanelMessage(panel, response.error || 'Could not load this section. Check the server and database mapping.', 'error');
            setDatabaseStatus(response.database, response.error || 'Database request failed.');
        }).always(() => {
            if (requestSequence[panel] === requestId) setLoading(panel, false);
        });
    }

    function showMappingNotes(panel, payload) {
        const notes = [];
        if (payload.missingClassifiers && payload.missingClassifiers.length) {
            notes.push(`Configure the missing value mappings: ${payload.missingClassifiers.join(', ')}.`);
        }
        if (payload.missingOptional && payload.missingOptional.length) {
            notes.push(`Unavailable metrics: ${payload.missingOptional.join(', ')}.`);
        }
        setPanelMessage(panel, notes.join(' '), notes.length ? 'warning' : '');
    }

    let callPeriod = 'day';
    let fleetStatus = 'All Vehicles';
    let appliedDashboardDate = $('#dashboard-date').val() || $('body').data('today');

    function selectedDashboardDate() {
        return appliedDashboardDate;
    }

    function loadDateFilteredPanels() {
        const dateInput = document.getElementById('dashboard-date');
        if (!dateInput.value) {
            dateInput.reportValidity();
            return;
        }
        appliedDashboardDate = dateInput.value;
        loadCall();
        loadFleet();
        loadCases();
    }

    function updateCallPeriodLabels() {
        const monthly = callPeriod === 'month';
        $('#call-flow-title').text(monthly ? 'Monthly Call Flow' : 'Daily Call Flow');
        $('#call-flow-hint').text(monthly
            ? 'Incoming vs handled calls by day in the selected month'
            : 'Incoming vs handled calls across the day');
        $('#call-hourly-title').text(monthly ? 'Daily Call Distribution' : 'Hourly Call Distribution');
    }

    function loadCall() {
        updateCallPeriodLabels();
        return requestPanel('call', 'api/call_analytics.php', {
            date: selectedDashboardDate(),
            period: callPeriod
        }).done(payload => {
            setKpis('call', payload.totals);
            showMappingNotes('call', payload);
            const hasData = !payload.empty;
            if (hasData) {
                const callDistribution = payload.distribution || payload.hourlyDistribution;
                if (payload.timeline.incoming) {
                    $('#call-flow-chart').siblings('.chart-empty').text(
                        `No ${payload.period === 'month' ? 'daily' : 'hourly'} data available.`
                    );
                    const datasets = [{
                        label: 'Incoming', data: payload.timeline.incoming, borderColor: '#087bfa',
                        backgroundColor: 'rgba(8,123,250,.10)', fill: true, tension: .35, pointRadius: 0, borderWidth: 2
                    }];
                    if (payload.timeline.handled) {
                        datasets.push({
                            label: 'Handled', data: payload.timeline.handled, borderColor: '#00bfae',
                            backgroundColor: 'transparent', tension: .35, pointRadius: 0, borderWidth: 2
                        });
                    }
                    renderChart('call-flow-chart', {
                        type: 'line',
                        data: {labels: payload.timeline.labels, datasets},
                        options: {
                            ...chartBase,
                            scales: {...chartBase.scales, x: {...chartBase.scales.x, ticks: {...chartBase.scales.x.ticks, maxTicksLimit: callPeriod === 'month' ? 8 : 24}}},
                            interaction: {mode: 'index', intersect: false},
                            plugins: {...chartBase.plugins, legend: {
                                display: true, position: 'top', align: 'end',
                                labels: {boxWidth: 7, boxHeight: 7, usePointStyle: true, color: '#788a90', font: {size: 8}}
                            }}
                        }
                    });
                    if (callDistribution) {
                        $('#call-hourly-chart').siblings('.chart-empty').text(
                            `No ${payload.period === 'month' ? 'daily' : 'hourly'} data available.`
                        );
                        renderChart('call-hourly-chart', {
                            type: 'bar',
                            data: {labels: payload.timeline.labels, datasets: [{data: callDistribution, backgroundColor: '#268fef', borderRadius: 5, maxBarThickness: 12}]},
                            options: {...chartBase, scales: {...chartBase.scales, x: {...chartBase.scales.x, ticks: {...chartBase.scales.x.ticks, maxTicksLimit: 6}}}}
                        });
                    } else {
                        destroyChart('call-hourly-chart');
                    }
                } else {
                    destroyChart('call-flow-chart');
                    destroyChart('call-hourly-chart');
                    const chartHelp = payload.period === 'month'
                        ? 'Map a date column to show daily data.'
                        : 'Map a date/time column with a time component to show hourly data.';
                    $('#call-flow-chart').siblings('.chart-empty').text(chartHelp);
                    $('#call-hourly-chart').siblings('.chart-empty').text(chartHelp);
                }
                renderDoughnut('call-outcome-chart', payload.answeredMissed, ['Answered', 'Missed'], ['#10c982', '#f43f5e']);
            } else {
                ['call-flow-chart', 'call-outcome-chart', 'call-hourly-chart'].forEach(destroyChart);
                setPanelMessage('call', 'No call records were found for the selected date range.');
            }
        });
    }

    function loadFleet() {
        return requestPanel('fleet', 'api/vehicle_analytics.php', {status: fleetStatus, date: selectedDashboardDate()}).done(payload => {
            setKpis('fleet', payload.totals);
            showMappingNotes('fleet', payload);
            const snapshot = payload.dailySnapshot;
            if (snapshot) {
                const configuredTotal = Number(payload.totals.total).toLocaleString();
                $('#fleet-date-note').text(`Daily snapshot for ${snapshot.date}. Total Vehicles is fixed at ${configuredTotal}; status, bikes, and the vehicle table are current live data.`);
            } else {
                const configuredTotal = Number(payload.totals.total).toLocaleString();
                $('#fleet-date-note').text(`No daily snapshot is recorded for ${payload.selectedDate}. Total Vehicles remains fixed at ${configuredTotal}; current vehicle data is still shown.`);
            }
            const statusDistribution = payload.statusDistribution || {};
            const statusLabels = Object.keys(statusDistribution);
            const statusColors = ['#10c982', '#aab8ca', '#ff9d16', '#f43f5e', '#6429e8'];
            renderDoughnut('fleet-active-chart', Object.values(statusDistribution), statusLabels, statusColors);
            const dailySegments = snapshot
                ? [['On-road', snapshot.onRoad, '#10c982'], ['Off-road', snapshot.offRoad, '#f43f5e']]
                : [];
            const dailyAvailabilityTotal = dailySegments.reduce((sum, segment) => sum + Number(segment[1] || 0), 0);
            $('#availability-bar').html(dailySegments.map(([name, count, color]) => {
                const width = dailyAvailabilityTotal ? Math.max(0, Number(count) / dailyAvailabilityTotal * 100) : 0;
                return `<span title="${escapeHtml(name)}: ${Number(count) || 0}" style="width:${width}%;background:${color}"></span>`;
            }).join(''));
            $('#availability-legend').html(dailySegments.map(([name, count, color]) => `<span style="--dot:${color}">${escapeHtml(name)} ${Number(count) || 0}</span>`).join(''));

            const types = snapshot ? snapshot.typeDistribution || {} : {};
            const labels = Object.keys(types);
            if (labels.length) {
                renderChart('fleet-type-chart', {
                    type: 'bar',
                    data: {labels, datasets: [{data: Object.values(types), backgroundColor: palette, borderRadius: 4, maxBarThickness: 24}]},
                    options: {...chartBase, indexAxis: 'y', scales: {x: chartBase.scales.y, y: {...chartBase.scales.x, ticks: {...chartBase.scales.x.ticks, autoSkip: false}}}}
                });
            } else {
                destroyChart('fleet-type-chart');
                $('#fleet-type-chart').siblings('.chart-empty').text('No daily snapshot');
            }
            renderVehicleTable(payload.vehicles || []);
            $('#vehicle-count').text(payload.vehicles.length.toLocaleString());
            if (payload.empty) setPanelMessage('fleet', 'No vehicles are available for this filter.');
        });
    }

    function renderVehicleTable(vehicles) {
        const $body = $('#vehicle-table').empty();
        if (!vehicles.length) {
            $body.append($('<tr>').append($('<td>', {colspan: 5, class: 'empty-state', text: 'No vehicles match this filter.'})));
            return;
        }
        vehicles.forEach(vehicle => {
            const statusClass = String(vehicle.status || '').toLowerCase().replace(/[^a-z0-9-]/g, '');
            const $row = $('<tr>');
            $row.append($('<td>').text(vehicle.number || '—'));
            $row.append($('<td>').text(vehicle.type || '—'));
            $row.append($('<td>').append($('<span>', {class: `vehicle-status ${statusClass}`, text: vehicle.status || '—', title: vehicle.statusDetails || ''})));
            $row.append($('<td>').text(vehicle.assignedCase || '—'));
            $row.append($('<td>').text(vehicle.driver || '—'));
            $body.append($row);
        });
    }

    function updateSelect(selector, values, allLabel) {
        const $select = $(selector);
        const current = $select.val();
        $select.empty().append($('<option>', {text: allLabel, value: allLabel}));
        (values || []).forEach(value => $select.append($('<option>', {text: value, value})));
        if ((values || []).includes(current)) $select.val(current);
    }

    function loadCases() {
        const date = selectedDashboardDate();
        const category = $('#case-category').val();
        return requestPanel('cases', 'api/case_analytics.php', {
            date,
            category
        }).done(payload => {
            setKpis('cases', payload.totals);
            showMappingNotes('cases', payload);
            updateSelect('#case-category', payload.availableCategories, 'All Categories');
            const categories = payload.categories || {};
            const labels = Object.keys(categories);
            const values = Object.values(categories);
            if (!payload.empty && labels.length) {
                renderDoughnut('case-type-chart', values, labels, palette);
                renderDoughnut('case-ratio-chart', payload.emergencyRatio, ['Emergency', 'Non-Emergency'], ['#f43f5e', '#268fef'], true);
                renderChart('case-category-chart', {
                    type: 'bar',
                    data: {labels, datasets: [{data: values, backgroundColor: palette, borderRadius: 4, maxBarThickness: 14}]},
                    options: {...chartBase, indexAxis: 'y', scales: {x: chartBase.scales.y, y: {...chartBase.scales.x, ticks: {...chartBase.scales.x.ticks, autoSkip: false, font: {size: 8}}}}}
                });
            } else {
                ['case-type-chart', 'case-ratio-chart', 'case-category-chart'].forEach(destroyChart);
                setPanelMessage('cases', 'No case records were found for the selected filters.');
            }
        });
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, character => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
        })[character]);
    }

    function refreshAll() {
        loadCall();
        loadFleet();
        loadCases();
        loadNotifications();
    }

    function loadNotifications() {
        $.ajax({url: 'api/notifications.php', dataType: 'json', cache: false})
            .done(result => {
                $('#notification-count').text(result.count === null ? '—' : result.count);
                $('#notifications-button').attr('title', result.message || 'Notifications');
                setDatabaseStatus(result.database, result.message);
            })
            .fail(xhr => {
                $('#notification-count').text('—');
                const response = xhr.responseJSON || {};
                setDatabaseStatus(response.database, response.error || 'Database status could not be checked.');
            });
    }

    function csvCell(value) {
        let safeValue = value === null || value === undefined ? '' : String(value);
        if (/^[=+\-@]/.test(safeValue)) safeValue = `'${safeValue}`;
        return `"${safeValue.replace(/"/g, '""')}"`;
    }

    function exportPanel(panel) {
        const data = latestData[panel];
        if (!data) {
            setPanelMessage(panel, 'There is no loaded report data to export.', 'warning');
            return;
        }
        const rows = [];
        Object.entries(data.totals || {}).forEach(([metric, value]) => {
            rows.push({row_type: 'metric', metric, value});
        });
        if (Array.isArray(data.vehicles)) {
            data.vehicles.forEach(vehicle => rows.push({
                row_type: 'vehicle',
                vehicle_number: vehicle.number,
                vehicle_type: vehicle.type,
                status: vehicle.status,
                assigned_case: vehicle.assignedCase,
                driver: vehicle.driver
            }));
        }
        if (data.timeline) {
            data.timeline.labels.forEach((hour, index) => rows.push({
                row_type: 'hourly',
                hour,
                incoming: data.timeline.incoming ? data.timeline.incoming[index] : null,
                handled: data.timeline.handled ? data.timeline.handled[index] : null
            }));
        }
        Object.entries(data.categories || {}).forEach(([category, value]) => rows.push({row_type: 'category', metric: category, value}));
        if (!rows.length) {
            setPanelMessage(panel, 'The selected report contains no rows to export.', 'warning');
            return;
        }
        const columns = [...new Set(rows.flatMap(row => Object.keys(row)))];
        const csv = [columns.map(csvCell).join(','), ...rows.map(row => columns.map(column => csvCell(row[column])).join(','))].join('\r\n');
        const blob = new Blob(['\ufeff', csv], {type: 'text/csv;charset=utf-8'});
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `emergency-${panel}-${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(link.href), 0);
    }

    $(function () {
        updateClock();
        window.setInterval(updateClock, 1000);
        setDatabaseStatus({enabled: $('body').data('db-enabled') === true || $('body').data('db-enabled') === 'true'});
        refreshAll();

        $('[data-period]').on('click', function () {
            $('[data-period]').removeClass('active');
            $(this).addClass('active');
            callPeriod = $(this).data('period');
            loadCall();
        });
        $('#apply-dashboard-date').on('click', loadDateFilteredPanels);

        $('[data-status]').on('click', function () {
            $('[data-status]').removeClass('active').attr('aria-selected', 'false');
            $(this).addClass('active').attr('aria-selected', 'true');
            fleetStatus = $(this).data('status');
            loadFleet();
        });
        $('#apply-case-filter').on('click', loadCases);
        $('#case-category').on('change', loadCases);
        $('#refresh-dashboard').on('click', refreshAll);
        $('#print-dashboard').on('click', () => window.print());
        $('#fullscreen-dashboard').on('click', async function () {
            try {
                if (!document.fullscreenElement) await document.documentElement.requestFullscreen();
                else await document.exitFullscreen();
            } catch (error) {
                setPanelMessage('call', 'Fullscreen mode is not available in this browser context.', 'warning');
            }
        });
        $('#export-dashboard').on('click', () => {
            const panel = window.prompt('Export which report? Enter call, fleet, or cases:', 'call');
            if (['call', 'fleet', 'cases'].includes(panel)) exportPanel(panel);
        });
        $('[data-export-panel]').on('click', function () {
            exportPanel($(this).data('export-panel'));
        });
        $('#notifications-button').on('click', () => {
            const $message = $('#cases-message');
            setPanelMessage('cases', $('#notifications-button').attr('title') || 'No notifications are configured.', 'warning');
            document.getElementById('panel-cases').scrollIntoView({behavior: 'smooth', block: 'start'});
        });

        let refreshTimer = null;
        $('#auto-refresh').on('change', function () {
            if (refreshTimer) window.clearInterval(refreshTimer);
            const seconds = Number($(this).val());
            refreshTimer = seconds > 0 ? window.setInterval(refreshAll, seconds * 1000) : null;
        });
    });
})();
