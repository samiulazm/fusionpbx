<?php

//includes files
	require_once dirname(__DIR__, 2) . "/resources/require.php";

//check permissions
	require_once "resources/check_auth.php";
	if (permission_exists('call_dashboard_view') || permission_exists('xml_cdr_view')) {
		//access granted
	}
	else {
		echo "access denied";
		exit;
	}

//add multi-lingual support
	$language = new text;
	$text = $language->get($settings->get('domain', 'language', 'en-us'));

//set timezone
	$time_zone = $_SESSION['domain']['time_zone']['name'] ?? 'UTC';

//get date range from request or default to current month
	$start_date = $_GET['start_date'] ?? date('Y-m-01');
	$end_date = $_GET['end_date'] ?? date('Y-m-d');
	$start_stamp = $start_date . ' 00:00:00';
	$end_stamp = $end_date . ' 23:59:59';

// ============================================================
// DEPARTMENT MAPPING - customize this for your extensions
// Maps extension numbers to department names
// ============================================================
	// Each entry: extension => [name, department, phone]
	$agent_directory = [
		'102' => ['Sales',         'Sales',     '09638017172'],
		'103' => ['Anika Apu',     'Sales',     '09638017173'],
		'104' => ['Shahinur',      'Sales',     '09638017174'],
		'105' => ['Mosa Bhai',     'Sales',     '09638017175'],
		'106' => ['Asif Mahmud',   'Sales',     '09638017176'],
		'107' => ['Rashad Mollik', 'Sales',     '09638017177'],
		'108' => ['Rasida Apu',    'Sales',     '09638017178'],
		'109' => ['Dina Apu',      'Sales',     '09638017179'],
		'110' => ['Badon',         'Sales',     '09638017180'],
		'111' => ['Rubair',        'Billing',   '09638017180'],
		'112' => ['Yeasir',        'Billing',   '09638017180'],
		'113' => ['Tuli Apu',      'Billing',   '09638017180'],
		'114' => ['Prosin',        'Billing',   '09638017180'],
		'115' => ['Support',       'Support',   '09638017170'],
		'116' => ['Fariha Apu',    'Support',   '09638017170'],
		'117' => ['Polok Bhai',    'Support',   '09638017170'],
		'118' => ['Taqi Bhai',     'Support',   '09638017170'],
		'119' => ['Rahad Bhai',    'Support',   '09638017170'],
		'120' => ['Afrida',        'Sales',     '09638017181'],
		'121' => ['Raziya',        'Sales',     '09638017182'],
		'122' => ['Sami',          'Sales',     '09638017183'],
		'123' => ['Rowshon',       'Sales',     '09638017184'],
		'124' => ['Arvina',        'Sales',     '09638017185'],
		'125' => ['Lamiya Riya',   'Sales',     '09638017186'],
	];

	// build lookup maps from agent_directory
	$extension_departments = [];
	$extension_names = [];
	foreach ($agent_directory as $ext => $info) {
		$extension_departments[$ext] = $info[1];
		$extension_names[$ext] = $info[0];
	}

// ============================================================
// QUERY 1: Overall call stats for the period
// ============================================================
	$sql = "SELECT ";
	$sql .= "COUNT(*) AS total_calls, ";
	$sql .= "COUNT(*) FILTER(WHERE direction = 'inbound') AS incoming, ";
	$sql .= "COUNT(*) FILTER(WHERE direction = 'outbound') AS outgoing, ";
	$sql .= "COUNT(*) FILTER(WHERE direction = 'local') AS internal, ";
	$sql .= "COUNT(*) FILTER(WHERE answer_stamp IS NOT NULL AND bridge_uuid IS NOT NULL) AS answered, ";
	$sql .= "COUNT(*) FILTER(WHERE missed_call = true) AS missed, ";
	$sql .= "COUNT(*) FILTER(WHERE status = 'no_answer' OR hangup_cause = 'NO_ANSWER') AS no_answer, ";
	$sql .= "COUNT(*) FILTER(WHERE status = 'busy' OR hangup_cause = 'USER_BUSY') AS busy, ";
	$sql .= "COUNT(*) FILTER(WHERE status = 'voicemail' OR voicemail_message = true) AS voicemail, ";
	$sql .= "COUNT(*) FILTER(WHERE status = 'cancelled' OR hangup_cause = 'ORIGINATOR_CANCEL') AS cancelled, ";
	$sql .= "COUNT(*) FILTER(WHERE status = 'failed' OR hangup_cause IN ('NORMAL_TEMPORARY_FAILURE','CALL_REJECTED','RECOVERY_ON_TIMER_EXPIRE')) AS failed ";
	$sql .= "FROM v_xml_cdr ";
	$sql .= "WHERE domain_uuid = :domain_uuid ";
	$sql .= "AND start_stamp >= :start_stamp::timestamptz ";
	$sql .= "AND start_stamp <= :end_stamp::timestamptz ";
	$sql .= "AND (leg = 'a' OR leg IS NULL) ";
	$parameters['domain_uuid'] = $_SESSION['domain_uuid'];
	$parameters['start_stamp'] = $start_stamp;
	$parameters['end_stamp'] = $end_stamp;
	$stats = $database->select($sql, $parameters, 'row');
	unset($sql, $parameters);

	$total_calls = $stats['total_calls'] ?? 0;
	$incoming = $stats['incoming'] ?? 0;
	$outgoing = $stats['outgoing'] ?? 0;
	$internal = $stats['internal'] ?? 0;
	$answered = $stats['answered'] ?? 0;
	$missed = $stats['missed'] ?? 0;
	$no_answer = $stats['no_answer'] ?? 0;
	$busy = $stats['busy'] ?? 0;
	$voicemail = $stats['voicemail'] ?? 0;
	$cancelled = $stats['cancelled'] ?? 0;
	$failed = $stats['failed'] ?? 0;
	$answer_rate = ($total_calls > 0) ? round(($answered / $total_calls) * 100, 1) : 0;

// ============================================================
// QUERY 2: Daily call data for line chart
// ============================================================
	$sql = "SELECT ";
	$sql .= "CAST(start_stamp AS date) AS call_date, ";
	$sql .= "COUNT(*) AS total_calls, ";
	$sql .= "COUNT(*) FILTER(WHERE answer_stamp IS NOT NULL AND bridge_uuid IS NOT NULL) AS answered, ";
	$sql .= "COUNT(*) FILTER(WHERE direction = 'inbound') AS incoming, ";
	$sql .= "COUNT(*) FILTER(WHERE direction = 'outbound') AS outgoing, ";
	$sql .= "COUNT(*) FILTER(WHERE missed_call = true) AS missed, ";
	$sql .= "COUNT(*) FILTER(WHERE status = 'failed' OR hangup_cause IN ('NORMAL_TEMPORARY_FAILURE','CALL_REJECTED','RECOVERY_ON_TIMER_EXPIRE')) AS failed ";
	$sql .= "FROM v_xml_cdr ";
	$sql .= "WHERE domain_uuid = :domain_uuid ";
	$sql .= "AND start_stamp >= :start_stamp::timestamptz ";
	$sql .= "AND start_stamp <= :end_stamp::timestamptz ";
	$sql .= "AND (leg = 'a' OR leg IS NULL) ";
	$sql .= "GROUP BY CAST(start_stamp AS date) ";
	$sql .= "ORDER BY call_date ";
	$parameters['domain_uuid'] = $_SESSION['domain_uuid'];
	$parameters['start_stamp'] = $start_stamp;
	$parameters['end_stamp'] = $end_stamp;
	$daily_data = $database->select($sql, $parameters, 'all');
	unset($sql, $parameters);

	$daily_labels = [];
	$daily_total = [];
	$daily_answered = [];
	$daily_incoming = [];
	$daily_outgoing = [];
	$daily_missed = [];
	$daily_failed = [];
	if (is_array($daily_data)) {
		foreach ($daily_data as $day) {
			$daily_labels[] = date('M d', strtotime($day['call_date']));
			$daily_total[] = $day['total_calls'];
			$daily_answered[] = $day['answered'];
			$daily_incoming[] = $day['incoming'];
			$daily_outgoing[] = $day['outgoing'];
			$daily_missed[] = $day['missed'];
			$daily_failed[] = $day['failed'];
		}
	}

// ============================================================
// QUERY 3: Per-extension stats for agent table
// Start from v_extensions so ALL extensions appear (even 0 calls)
// ============================================================
	$sql = "SELECT ";
	$sql .= "e.extension AS ext, ";
	$sql .= "COALESCE(e.effective_caller_id_name, e.description) AS agent_name, ";
	$sql .= "COUNT(c.xml_cdr_uuid) AS total_calls, ";
	// Answered: call was connected
	$sql .= "COUNT(c.xml_cdr_uuid) FILTER(WHERE c.answer_stamp IS NOT NULL AND c.bridge_uuid IS NOT NULL) AS answered, ";
	// Incoming / Outgoing (direction)
	$sql .= "COUNT(c.xml_cdr_uuid) FILTER(WHERE c.direction = 'inbound') AS incoming, ";
	$sql .= "COUNT(c.xml_cdr_uuid) FILTER(WHERE c.direction = 'outbound') AS outgoing, ";
	// Failed: NOT answered AND hard failure
	$sql .= "COUNT(c.xml_cdr_uuid) FILTER(WHERE (c.answer_stamp IS NULL OR c.bridge_uuid IS NULL) AND (c.status = 'failed' OR c.hangup_cause IN ('NORMAL_TEMPORARY_FAILURE','CALL_REJECTED','RECOVERY_ON_TIMER_EXPIRE'))) AS failed, ";
	// Missed: NOT answered AND NOT failed AND missed_call
	$sql .= "COUNT(c.xml_cdr_uuid) FILTER(WHERE (c.answer_stamp IS NULL OR c.bridge_uuid IS NULL) AND c.missed_call = true AND NOT (c.status = 'failed' OR c.hangup_cause IN ('NORMAL_TEMPORARY_FAILURE','CALL_REJECTED','RECOVERY_ON_TIMER_EXPIRE'))) AS missed, ";
	// No Answer: all remaining unanswered (NOT answered, NOT failed, NOT missed)
	$sql .= "COUNT(c.xml_cdr_uuid) FILTER(WHERE (c.answer_stamp IS NULL OR c.bridge_uuid IS NULL) AND NOT (c.status = 'failed' OR c.hangup_cause IN ('NORMAL_TEMPORARY_FAILURE','CALL_REJECTED','RECOVERY_ON_TIMER_EXPIRE')) AND (c.missed_call IS DISTINCT FROM true)) AS no_answer ";
	$sql .= "FROM v_extensions e ";
	$sql .= "LEFT JOIN v_xml_cdr c ON c.extension_uuid = e.extension_uuid ";
	$sql .= "AND c.domain_uuid = :domain_uuid2 ";
	$sql .= "AND c.start_stamp >= :start_stamp2::timestamptz ";
	$sql .= "AND c.start_stamp <= :end_stamp2::timestamptz ";
	$sql .= "AND (c.leg = 'a' OR c.leg IS NULL) ";
	$sql .= "WHERE e.domain_uuid = :domain_uuid ";
	$sql .= "AND e.enabled = 'true' ";
	$sql .= "GROUP BY e.extension, agent_name ";
	$sql .= "ORDER BY total_calls DESC, e.extension ASC ";
	$parameters['domain_uuid'] = $_SESSION['domain_uuid'];
	$parameters['domain_uuid2'] = $_SESSION['domain_uuid'];
	$parameters['start_stamp2'] = $start_stamp;
	$parameters['end_stamp2'] = $end_stamp;
	$agent_data_raw = $database->select($sql, $parameters, 'all');
	unset($sql, $parameters);

	// filter to only our mapped extensions and apply names from directory
	$agent_data = [];
	if (is_array($agent_data_raw)) {
		foreach ($agent_data_raw as $row) {
			$ext = $row['ext'];
			// only include extensions in our agent directory
			if (!isset($agent_directory[$ext])) {
				continue;
			}
			// use our hardcoded name (fallback to DB name)
			$row['agent_name'] = $extension_names[$ext] ?? $row['agent_name'] ?? $ext;
			$agent_data[] = $row;
		}
	}

	// if some mapped extensions had no v_extensions row, add them with 0 counts
	$found_exts = array_column($agent_data, 'ext');
	foreach ($agent_directory as $ext => $info) {
		if (!in_array($ext, $found_exts)) {
			$agent_data[] = [
				'ext' => $ext,
				'agent_name' => $info[0],
				'total_calls' => 0,
				'answered' => 0,
				'incoming' => 0,
				'outgoing' => 0,
				'failed' => 0,
				'missed' => 0,
				'no_answer' => 0,
			];
		}
	}

	// sort: extensions with most calls first, then by ext number
	usort($agent_data, function($a, $b) {
		if ($b['total_calls'] != $a['total_calls']) {
			return $b['total_calls'] - $a['total_calls'];
		}
		return strcmp($a['ext'], $b['ext']);
	});

	// build department aggregation
	$departments = [];
	foreach ($agent_data as &$agent) {
		$ext = $agent['ext'];
		$dept = $extension_departments[$ext] ?? 'Other';
		$agent['department'] = $dept;

		if (!isset($departments[$dept])) {
			$departments[$dept] = [
				'agents' => 0,
				'total_calls' => 0,
				'answered' => 0,
				'failed' => 0,
			];
		}
		$departments[$dept]['agents']++;
		$departments[$dept]['total_calls'] += $agent['total_calls'];
		$departments[$dept]['answered'] += $agent['answered'];
		$departments[$dept]['failed'] += $agent['failed'];
	}
	unset($agent);

// ============================================================
// PAGE OUTPUT
// ============================================================

//include header
	$document['title'] = 'Call Dashboard';
	require_once "resources/header.php";

?>

<style>
	.cd-container {
		max-width: 1400px;
		margin: 0 auto;
		padding: 10px;
	}
	.cd-header {
		display: flex;
		justify-content: space-between;
		align-items: center;
		flex-wrap: wrap;
		gap: 10px;
		margin-bottom: 20px;
	}
	.cd-header h2 {
		margin: 0;
		font-size: 22px;
		color: #333;
	}
	.cd-date-filter {
		display: flex;
		gap: 8px;
		align-items: center;
	}
	.cd-date-filter input[type="date"] {
		padding: 6px 10px;
		border: 1px solid #ccc;
		border-radius: 4px;
		font-size: 13px;
	}
	.cd-date-filter button {
		padding: 6px 16px;
		background: #2a9df4;
		color: #fff;
		border: none;
		border-radius: 4px;
		cursor: pointer;
		font-size: 13px;
	}
	.cd-date-filter button:hover {
		background: #1a8de4;
	}

	/* Summary Cards */
	.cd-cards {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
		gap: 15px;
		margin-bottom: 25px;
	}
	.cd-card {
		background: #fff;
		border-radius: 8px;
		padding: 20px;
		text-align: center;
		box-shadow: 0 2px 8px rgba(0,0,0,0.08);
		transition: transform 0.2s;
	}
	.cd-card:hover {
		transform: translateY(-2px);
		box-shadow: 0 4px 12px rgba(0,0,0,0.12);
	}
	.cd-card-value {
		font-size: 32px;
		font-weight: 700;
		margin-bottom: 5px;
	}
	.cd-card-label {
		font-size: 13px;
		color: #888;
		text-transform: uppercase;
		letter-spacing: 0.5px;
	}
	.cd-card.total .cd-card-value { color: #2a9df4; }
	.cd-card.incoming .cd-card-value { color: #03c04a; }
	.cd-card.outgoing .cd-card-value { color: #f59e0b; }
	.cd-card.failed .cd-card-value { color: #ef4444; }
	.cd-card.rate .cd-card-value { color: #8b5cf6; }

	/* Chart Row */
	.cd-chart-row {
		display: grid;
		grid-template-columns: 1fr 2fr;
		gap: 20px;
		margin-bottom: 25px;
	}
	@media (max-width: 900px) {
		.cd-chart-row {
			grid-template-columns: 1fr;
		}
	}
	.cd-panel {
		background: #fff;
		border-radius: 8px;
		padding: 20px;
		box-shadow: 0 2px 8px rgba(0,0,0,0.08);
	}
	.cd-panel-title {
		font-size: 16px;
		font-weight: 600;
		color: #333;
		margin-bottom: 15px;
		padding-bottom: 8px;
		border-bottom: 2px solid #f0f0f0;
	}
	.cd-chart-container {
		position: relative;
		width: 100%;
	}
	.cd-doughnut-container {
		max-width: 300px;
		margin: 0 auto;
	}

	/* Tables */
	.cd-table {
		width: 100%;
		border-collapse: collapse;
		font-size: 13px;
	}
	.cd-table th {
		background: #f8f9fa;
		padding: 10px 12px;
		text-align: left;
		font-weight: 600;
		color: #555;
		border-bottom: 2px solid #e9ecef;
		white-space: nowrap;
	}
	.cd-table td {
		padding: 8px 12px;
		border-bottom: 1px solid #f0f0f0;
	}
	.cd-table tr:hover td {
		background: #f8f9fa;
	}
	.cd-table .num {
		text-align: center;
	}
	.cd-table .total-row td {
		font-weight: 700;
		background: #f0f4ff;
		border-top: 2px solid #d0d7e6;
	}
	.cd-badge {
		display: inline-block;
		padding: 2px 8px;
		border-radius: 12px;
		font-size: 11px;
		font-weight: 600;
		color: #fff;
	}
	.cd-badge-sales { background: #2a9df4; }
	.cd-badge-billing { background: #f59e0b; }
	.cd-badge-support { background: #03c04a; }
	.cd-badge-retention { background: #8b5cf6; }
	.cd-badge-other { background: #6b7280; }

	/* Tooltip on Total cell */
	.cd-total-tip {
		position: relative;
		cursor: pointer;
		text-decoration: underline dotted #aaa;
		text-underline-offset: 3px;
	}
	.cd-total-tip:hover {
		background: #eef4ff;
	}
	.cd-tip-box {
		display: none;
		position: absolute;
		z-index: 999;
		left: 0;
		top: calc(100% + 4px);
		background: #1e293b;
		color: #f1f5f9;
		border-radius: 8px;
		padding: 14px 16px;
		font-size: 13px;
		box-shadow: 0 4px 16px rgba(0,0,0,0.3);
		width: 210px;
	}
	.cd-total-tip:hover .cd-tip-box {
		display: block;
	}
	.cd-tip-head {
		color: #60a5fa;
		font-weight: 700;
		font-size: 12px;
		margin-bottom: 4px;
	}
	.cd-tip-row {
		display: flex;
		justify-content: space-between;
		padding: 3px 0;
	}
	.cd-tip-row span:first-child { color: #94a3b8; }
	.cd-tip-row span:last-child { color: #fff; font-weight: 600; }
	.cd-tip-row.cd-tip-total-row span:last-child { color: #60a5fa; font-weight: 700; }
	.cd-tip-hr { border: none; border-top: 1px solid #334155; margin: 6px 0; }

	.cd-dept-chart-row {
		display: grid;
		grid-template-columns: 1fr 1fr;
		gap: 20px;
		margin-bottom: 25px;
	}
	@media (max-width: 900px) {
		.cd-dept-chart-row {
			grid-template-columns: 1fr;
		}
	}

	/* Agent Performance Table */
	.cd-agent-table {
		width: 100%;
		border-collapse: collapse;
		font-size: 13px;
		border: 1px solid #e2e8f0;
		border-radius: 8px;
	}
	.cd-agent-table .num { text-align: center; }
	/* Group header row */
	.cd-group-header th {
		padding: 8px 12px;
		font-size: 11px;
		font-weight: 700;
		text-transform: uppercase;
		letter-spacing: 0.8px;
		text-align: center;
		border-bottom: 1px solid #e2e8f0;
	}
	.cd-grp-agent { background: #f0f4ff; color: #3b5998; border-right: 2px solid #d0d7e6; }
	.cd-grp-calls { background: #f0fdf4; color: #166534; border-right: 2px solid #bbf7d0; }
	.cd-grp-status { background: #fef2f2; color: #991b1b; border-right: 2px solid #fecaca; }
	.cd-grp-rate { background: #f5f3ff; color: #5b21b6; }
	/* Column header row */
	.cd-col-header th {
		padding: 10px 12px;
		font-weight: 600;
		font-size: 12px;
		color: #555;
		background: #fafbfc;
		border-bottom: 2px solid #e2e8f0;
		white-space: nowrap;
	}
	.cd-col-agent { border-right: none; }
	.cd-col-header .cd-col-agent:last-of-type,
	.cd-agent-table td.cd-col-agent:nth-child(3) { border-right: 2px solid #d0d7e6; }
	.cd-col-header .cd-col-calls:last-of-type,
	.cd-agent-table td.cd-col-calls:nth-child(6) { border-right: 2px solid #bbf7d0; }
	.cd-col-header .cd-col-status:last-of-type,
	.cd-agent-table td.cd-col-status:nth-child(9) { border-right: 2px solid #fecaca; }
	/* Data rows */
	.cd-agent-table tbody td {
		padding: 10px 12px;
		border-bottom: 1px solid #f0f0f0;
	}
	.cd-agent-table tbody tr:hover td {
		background: #f8faff !important;
	}
	.cd-agent-table tbody tr:nth-child(even) td {
		background: #fafbfc;
	}
	.cd-agent-name { font-weight: 500; }
	.cd-answered { color: #166534; font-weight: 600; }
	.cd-unanswered { color: #991b1b; }
	/* Total row */
	.cd-agent-total td {
		font-weight: 700;
		background: #f0f4ff !important;
		border-top: 2px solid #d0d7e6;
		padding: 12px;
	}

	/* Progress bar for answer rate */
	.cd-progress {
		width: 100%;
		background: #e9ecef;
		border-radius: 4px;
		height: 6px;
		overflow: hidden;
	}
	.cd-progress-bar {
		height: 100%;
		border-radius: 4px;
		transition: width 0.3s;
	}
</style>

<div class="cd-container">

	<!-- Header with Date Filter -->
	<div class="cd-header">
		<h2><span class="fas fa-chart-line" style="margin-right: 8px; color: #2a9df4;"></span>IP PBX Call Dashboard</h2>
		<form class="cd-date-filter" method="get">
			<label>From:</label>
			<input type="date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
			<label>To:</label>
			<input type="date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
			<button type="submit"><span class="fas fa-filter"></span> Filter</button>
		</form>
	</div>

	<!-- Summary Cards -->
	<div class="cd-cards">
		<div class="cd-card total">
			<div class="cd-card-value"><?php echo number_format($total_calls); ?></div>
			<div class="cd-card-label">Total Calls</div>
		</div>
		<div class="cd-card incoming">
			<div class="cd-card-value"><?php echo number_format($incoming); ?></div>
			<div class="cd-card-label">Incoming</div>
		</div>
		<div class="cd-card outgoing">
			<div class="cd-card-value"><?php echo number_format($outgoing); ?></div>
			<div class="cd-card-label">Outgoing</div>
		</div>
		<div class="cd-card failed">
			<div class="cd-card-value"><?php echo number_format($failed); ?></div>
			<div class="cd-card-label">Failed</div>
		</div>
		<div class="cd-card rate">
			<div class="cd-card-value"><?php echo $answer_rate; ?>%</div>
			<div class="cd-card-label">Answer Rate</div>
		</div>
	</div>

	<!-- Charts Row: Doughnut + Line -->
	<div class="cd-chart-row">

		<!-- Call Status Breakdown Doughnut -->
		<div class="cd-panel">
			<div class="cd-panel-title">Call Status Breakdown</div>
			<div class="cd-chart-container cd-doughnut-container">
				<canvas id="statusDoughnutChart"></canvas>
			</div>
			<table class="cd-table" style="margin-top: 15px;">
				<tr><th>Status</th><th class="num">Count</th><th class="num">%</th></tr>
				<?php
				$status_data = [
					'Answered' => $answered,
					'No Answer' => $no_answer,
					'Busy' => $busy,
					'Missed' => $missed,
					'Voicemail' => $voicemail,
					'Cancelled' => $cancelled,
					'Failed' => $failed,
				];
				foreach ($status_data as $label => $count) {
					$pct = ($total_calls > 0) ? round(($count / $total_calls) * 100, 1) : 0;
					echo "<tr><td>{$label}</td><td class='num'>{$count}</td><td class='num'>{$pct}%</td></tr>\n";
				}
				?>
				<tr class="total-row"><td>TOTAL</td><td class="num"><?php echo $total_calls; ?></td><td class="num">100%</td></tr>
			</table>
		</div>

		<!-- Daily Call Trend Line Chart -->
		<div class="cd-panel">
			<div class="cd-panel-title">Daily Call Trend (<?php echo date('F Y', strtotime($start_date)); ?>)</div>
			<div class="cd-chart-container" style="height: 350px;">
				<canvas id="dailyTrendChart"></canvas>
			</div>
		</div>
	</div>

	<!-- Department Performance -->
	<div class="cd-dept-chart-row">
		<div class="cd-panel">
			<div class="cd-panel-title">Department Performance</div>
			<div class="cd-chart-container" style="height: 300px;">
				<canvas id="deptBarChart"></canvas>
			</div>
		</div>
		<div class="cd-panel">
			<div class="cd-panel-title">Department Summary</div>
			<table class="cd-table">
				<tr>
					<th>Department</th>
					<th class="num">Agents</th>
					<th class="num">Total</th>
					<th class="num">Answered</th>
					<th class="num">Failed</th>
					<th class="num">Answer Rate</th>
				</tr>
				<?php
				$dept_order = ['Sales', 'Billing', 'Support'];
				$dept_total_agents = 0;
				$dept_total_calls = 0;
				$dept_total_answered = 0;
				$dept_total_failed = 0;
				foreach ($dept_order as $dept_name) {
					$d = $departments[$dept_name] ?? ['agents' => 0, 'total_calls' => 0, 'answered' => 0, 'failed' => 0];
					$dept_rate = ($d['total_calls'] > 0) ? round(($d['answered'] / $d['total_calls']) * 100, 1) : 0;
					$badge_class = 'cd-badge-' . strtolower($dept_name);
					$dept_total_agents += $d['agents'];
					$dept_total_calls += $d['total_calls'];
					$dept_total_answered += $d['answered'];
					$dept_total_failed += $d['failed'];
					echo "<tr>";
					echo "<td><span class='cd-badge {$badge_class}'>{$dept_name}</span></td>";
					echo "<td class='num'>{$d['agents']}</td>";
					echo "<td class='num'>".number_format($d['total_calls'])."</td>";
					echo "<td class='num'>".number_format($d['answered'])."</td>";
					echo "<td class='num'>".number_format($d['failed'])."</td>";
					echo "<td class='num'>";
					echo "<div style='display:flex;align-items:center;justify-content:center;gap:8px;'>";
					echo "<span>{$dept_rate}%</span>";
					$bar_color = ($dept_rate >= 80) ? '#03c04a' : (($dept_rate >= 60) ? '#f59e0b' : '#ef4444');
					echo "<div class='cd-progress' style='width:60px;'><div class='cd-progress-bar' style='width:{$dept_rate}%;background:{$bar_color};'></div></div>";
					echo "</div></td>";
					echo "</tr>\n";
				}
				$overall_rate = ($dept_total_calls > 0) ? round(($dept_total_answered / $dept_total_calls) * 100, 1) : 0;
				echo "<tr class='total-row'>";
				echo "<td>TOTAL</td>";
				echo "<td class='num'>{$dept_total_agents}</td>";
				echo "<td class='num'>".number_format($dept_total_calls)."</td>";
				echo "<td class='num'>".number_format($dept_total_answered)."</td>";
				echo "<td class='num'>".number_format($dept_total_failed)."</td>";
				echo "<td class='num'>{$overall_rate}%</td>";
				echo "</tr>";
				?>
			</table>
		</div>
	</div>

	<!-- Agent Performance Table -->
	<div class="cd-panel" style="margin-bottom: 25px;">
		<div class="cd-panel-title">Agent Performance</div>
		<div style="overflow-x: auto;">
			<table class="cd-agent-table">
				<thead>
					<tr class="cd-group-header">
						<th colspan="3" class="cd-grp cd-grp-agent">Agent Info</th>
						<th colspan="3" class="cd-grp cd-grp-calls">Call Volume</th>
						<th colspan="3" class="cd-grp cd-grp-status">Unanswered Breakdown</th>
						<th class="cd-grp cd-grp-rate">Result</th>
					</tr>
					<tr class="cd-col-header">
						<th class="cd-col-agent" style="width:55px;">Ext</th>
						<th class="cd-col-agent">Name</th>
						<th class="cd-col-agent" style="width:90px;">Dept</th>
						<th class="cd-col-calls num" style="width:70px;">Total</th>
						<th class="cd-col-calls num" style="width:80px;">Answered</th>
						<th class="cd-col-calls num" style="width:80px;">Unanswered</th>
						<th class="cd-col-status num" style="width:65px;">Failed</th>
						<th class="cd-col-status num" style="width:65px;">Missed</th>
						<th class="cd-col-status num" style="width:80px;">No Answer</th>
						<th class="cd-col-rate num" style="min-width:120px;">Answer Rate</th>
					</tr>
				</thead>
				<tbody>
				<?php
				$grand_total = 0;
				$grand_answered = 0;
				$grand_unanswered = 0;
				$grand_failed = 0;
				$grand_missed = 0;
				$grand_no_answer = 0;
				if (is_array($agent_data)) {
					foreach ($agent_data as $agent) {
						$ext = htmlspecialchars($agent['ext']);
						$name = htmlspecialchars($agent['agent_name'] ?? $ext);
						$dept = $agent['department'];
						$a_total = $agent['total_calls'];
						$a_answered = $agent['answered'];
						$a_incoming = $agent['incoming'];
						$a_outgoing = $agent['outgoing'];
						$a_failed = $agent['failed'];
						$a_missed = $agent['missed'];
						$a_no_answer = $agent['no_answer'];
						$a_unanswered = $a_total - $a_answered;
						$a_internal = $a_total - $a_incoming - $a_outgoing;
						if ($a_internal < 0) $a_internal = 0;
						$a_rate = ($a_total > 0) ? round(($a_answered / $a_total) * 100, 1) : 0;

						$grand_total += $a_total;
						$grand_answered += $a_answered;
						$grand_unanswered += $a_unanswered;
						$grand_failed += $a_failed;
						$grand_missed += $a_missed;
						$grand_no_answer += $a_no_answer;

						$badge_class = 'cd-badge-' . strtolower($dept);
						$bar_color = ($a_rate >= 80) ? '#03c04a' : (($a_rate >= 60) ? '#f59e0b' : '#ef4444');
						$rate_bg = ($a_rate >= 80) ? '#f0fdf4' : (($a_rate >= 60) ? '#fffbeb' : '#fef2f2');

						$tip_internal = ($a_internal > 0) ? "<div class='cd-tip-row'><span>Internal</span><span>{$a_internal}</span></div>" : "";

						echo "<tr>";
						// Agent Info
						echo "<td class='cd-col-agent'>{$ext}</td>";
						echo "<td class='cd-col-agent cd-agent-name'>{$name}</td>";
						echo "<td class='cd-col-agent'><span class='cd-badge {$badge_class}'>{$dept}</span></td>";
						// Call Volume
						echo "<td class='cd-col-calls num cd-total-tip'><strong>{$a_total}</strong>";
						echo "<div class='cd-tip-box'>";
						echo "<div class='cd-tip-head'>By Status</div>";
						echo "<div class='cd-tip-row'><span>Answered</span><span>{$a_answered}</span></div>";
						echo "<div class='cd-tip-row'><span>Failed</span><span>{$a_failed}</span></div>";
						echo "<div class='cd-tip-row'><span>Missed</span><span>{$a_missed}</span></div>";
						echo "<div class='cd-tip-row'><span>No Answer</span><span>{$a_no_answer}</span></div>";
						echo "<hr class='cd-tip-hr'>";
						echo "<div class='cd-tip-head'>By Direction</div>";
						echo "<div class='cd-tip-row'><span>Incoming</span><span>{$a_incoming}</span></div>";
						echo "<div class='cd-tip-row'><span>Outgoing</span><span>{$a_outgoing}</span></div>";
						echo $tip_internal;
						echo "<hr class='cd-tip-hr'>";
						echo "<div class='cd-tip-row cd-tip-total-row'><span>Total</span><span>{$a_total}</span></div>";
						echo "</div></td>";
						echo "<td class='cd-col-calls num cd-answered'>{$a_answered}</td>";
						echo "<td class='cd-col-calls num cd-unanswered'>{$a_unanswered}</td>";
						// Unanswered Breakdown
						echo "<td class='cd-col-status num'>{$a_failed}</td>";
						echo "<td class='cd-col-status num'>{$a_missed}</td>";
						echo "<td class='cd-col-status num'>{$a_no_answer}</td>";
						// Answer Rate
						echo "<td class='cd-col-rate num' style='background:{$rate_bg};'>";
						echo "<div style='display:flex;align-items:center;justify-content:center;gap:8px;'>";
						echo "<strong style='color:{$bar_color};font-size:14px;'>{$a_rate}%</strong>";
						echo "<div class='cd-progress' style='width:60px;'><div class='cd-progress-bar' style='width:{$a_rate}%;background:{$bar_color};'></div></div>";
						echo "</div></td>";
						echo "</tr>\n";
					}
				}
				$grand_rate = ($grand_total > 0) ? round(($grand_answered / $grand_total) * 100, 1) : 0;
				$grand_bar = ($grand_rate >= 80) ? '#03c04a' : (($grand_rate >= 60) ? '#f59e0b' : '#ef4444');
				echo "<tr class='cd-agent-total'>";
				echo "<td colspan='3'>TOTAL <span style='color:#888;'>(".count($agent_data ?? [])." Agents)</span></td>";
				echo "<td class='num'><strong>".number_format($grand_total)."</strong></td>";
				echo "<td class='num'>".number_format($grand_answered)."</td>";
				echo "<td class='num'>".number_format($grand_unanswered)."</td>";
				echo "<td class='num'>".number_format($grand_failed)."</td>";
				echo "<td class='num'>".number_format($grand_missed)."</td>";
				echo "<td class='num'>".number_format($grand_no_answer)."</td>";
				echo "<td class='num'><strong style='color:{$grand_bar};font-size:14px;'>{$grand_rate}%</strong></td>";
				echo "</tr>";
				?>
				</tbody>
			</table>
		</div>
	</div>

</div>

<!-- Chart.js Scripts -->
<script src="<?php echo PROJECT_PATH; ?>/resources/chartjs/chart.min.js"></script>
<script>

// ---- Call Status Doughnut Chart ----
new Chart(document.getElementById('statusDoughnutChart').getContext('2d'), {
	type: 'doughnut',
	data: {
		labels: ['Answered', 'No Answer', 'Busy', 'Missed', 'Voicemail', 'Cancelled', 'Failed'],
		datasets: [{
			data: [
				<?php echo $answered; ?>,
				<?php echo $no_answer; ?>,
				<?php echo $busy; ?>,
				<?php echo $missed; ?>,
				<?php echo $voicemail; ?>,
				<?php echo $cancelled; ?>,
				<?php echo $failed; ?>
			],
			backgroundColor: [
				'#03c04a',
				'#f59e0b',
				'#ef4444',
				'#ff6b6b',
				'#8b5cf6',
				'#6b7280',
				'#dc2626'
			],
			borderWidth: 2,
			borderColor: '#fff'
		}]
	},
	options: {
		responsive: true,
		maintainAspectRatio: true,
		cutout: '60%',
		plugins: {
			legend: {
				display: true,
				position: 'bottom',
				labels: {
					padding: 12,
					usePointStyle: true,
					pointStyle: 'circle',
					font: { size: 11 }
				}
			},
			tooltip: {
				callbacks: {
					label: function(ctx) {
						var total = ctx.dataset.data.reduce((a, b) => a + b, 0);
						var pct = total > 0 ? ((ctx.parsed / total) * 100).toFixed(1) : 0;
						return ctx.label + ': ' + ctx.parsed + ' (' + pct + '%)';
					}
				}
			}
		}
	},
	plugins: [{
		id: 'centerText',
		beforeDraw(chart) {
			const {ctx, chartArea: {top, width, height}} = chart;
			ctx.save();
			ctx.font = 'bold 28px Arial';
			ctx.textBaseline = 'middle';
			ctx.textAlign = 'center';
			ctx.fillStyle = '#333';
			ctx.fillText('<?php echo $answer_rate; ?>%', width / 2, top + height / 2 - 8);
			ctx.font = '12px Arial';
			ctx.fillStyle = '#888';
			ctx.fillText('Answer Rate', width / 2, top + height / 2 + 16);
			ctx.restore();
		}
	}]
});

// ---- Daily Call Trend Line Chart ----
new Chart(document.getElementById('dailyTrendChart').getContext('2d'), {
	type: 'line',
	data: {
		labels: <?php echo json_encode($daily_labels); ?>,
		datasets: [
			{
				label: 'Total Calls',
				data: <?php echo json_encode($daily_total); ?>,
				borderColor: '#2a9df4',
				backgroundColor: 'rgba(42, 157, 244, 0.1)',
				fill: true,
				tension: 0.3,
				pointRadius: 3,
				pointHoverRadius: 6,
				borderWidth: 2
			},
			{
				label: 'Answered',
				data: <?php echo json_encode($daily_answered); ?>,
				borderColor: '#03c04a',
				backgroundColor: 'rgba(3, 192, 74, 0.05)',
				fill: false,
				tension: 0.3,
				pointRadius: 2,
				pointHoverRadius: 5,
				borderWidth: 2
			},
			{
				label: 'Incoming',
				data: <?php echo json_encode($daily_incoming); ?>,
				borderColor: '#8b5cf6',
				fill: false,
				tension: 0.3,
				pointRadius: 2,
				pointHoverRadius: 5,
				borderWidth: 1.5,
				borderDash: [5, 3]
			},
			{
				label: 'Outgoing',
				data: <?php echo json_encode($daily_outgoing); ?>,
				borderColor: '#f59e0b',
				fill: false,
				tension: 0.3,
				pointRadius: 2,
				pointHoverRadius: 5,
				borderWidth: 1.5,
				borderDash: [5, 3]
			},
			{
				label: 'Failed',
				data: <?php echo json_encode($daily_failed); ?>,
				borderColor: '#ef4444',
				fill: false,
				tension: 0.3,
				pointRadius: 2,
				pointHoverRadius: 5,
				borderWidth: 1.5
			}
		]
	},
	options: {
		responsive: true,
		maintainAspectRatio: false,
		interaction: {
			mode: 'index',
			intersect: false
		},
		plugins: {
			legend: {
				display: true,
				position: 'top',
				labels: {
					usePointStyle: true,
					pointStyle: 'line',
					font: { size: 11 },
					padding: 15
				}
			},
			tooltip: {
				mode: 'index',
				intersect: false
			}
		},
		scales: {
			x: {
				grid: { display: false },
				ticks: { font: { size: 10 }, maxRotation: 45 }
			},
			y: {
				beginAtZero: true,
				grid: { color: 'rgba(0,0,0,0.05)' },
				ticks: { font: { size: 11 } }
			}
		}
	}
});

// ---- Department Performance Bar Chart ----
new Chart(document.getElementById('deptBarChart').getContext('2d'), {
	type: 'bar',
	data: {
		labels: <?php echo json_encode(array_keys($departments)); ?>,
		datasets: [
			{
				label: 'Total Calls',
				data: <?php echo json_encode(array_values(array_map(function($d) { return $d['total_calls']; }, $departments))); ?>,
				backgroundColor: 'rgba(42, 157, 244, 0.7)',
				borderColor: '#2a9df4',
				borderWidth: 1,
				borderRadius: 4
			},
			{
				label: 'Answered',
				data: <?php echo json_encode(array_values(array_map(function($d) { return $d['answered']; }, $departments))); ?>,
				backgroundColor: 'rgba(3, 192, 74, 0.7)',
				borderColor: '#03c04a',
				borderWidth: 1,
				borderRadius: 4
			},
			{
				label: 'Failed',
				data: <?php echo json_encode(array_values(array_map(function($d) { return $d['failed']; }, $departments))); ?>,
				backgroundColor: 'rgba(239, 68, 68, 0.7)',
				borderColor: '#ef4444',
				borderWidth: 1,
				borderRadius: 4
			}
		]
	},
	options: {
		responsive: true,
		maintainAspectRatio: false,
		plugins: {
			legend: {
				display: true,
				position: 'top',
				labels: {
					usePointStyle: true,
					pointStyle: 'rect',
					font: { size: 11 },
					padding: 12
				}
			}
		},
		scales: {
			x: {
				grid: { display: false }
			},
			y: {
				beginAtZero: true,
				grid: { color: 'rgba(0,0,0,0.05)' }
			}
		}
	}
});

</script>

<?php

//include footer
	require_once "resources/footer.php";

?>
