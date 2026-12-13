<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The panels show no data, no permission and an unavailable data source
 * through the shared intropage_panel_state(), and so does the stored-data
 * lookup. (The reload endpoint exits, so its states are checked in a browser.)
 */

require_once __DIR__ . '/../../includes/functions.php';

foreach (['alert', 'analyze', 'busiest', 'graphs', 'mactrack', 'misc', 'poller', 'syslog', 'system', 'thold', 'top5'] as $file) {
	require_once __DIR__ . '/../../panellib/' . $file . '.php';
}

if (!function_exists('get_cacti_version')) {
	/**
	 * Stub for Cacti's installed version lookup, which graph_host_template()
	 * calls when CACTI_VERSION is not defined.
	 *
	 * @return string A supported Cacti version.
	 */
	function get_cacti_version() {
		return '1.2.32';
	}
}

/**
 * Runs a panel update function with every query answered empty and returns
 * the panel data it saved.
 *
 * @param string $function The panel update function.
 * @param array  $rows     SQL fragment => row the single-row queries
 *                         holding it return.
 *
 * @return string The saved panel data, or '' when nothing was saved.
 */
function states_render(string $function, array $rows = []): string {
	$GLOBALS['__test_db_calls'] = [];
	$GLOBALS['__test_query']    = function ($kind, $sql) use ($rows) {
		foreach ($rows as $fragment => $row) {
			if ($kind === 'row' && strpos($sql, $fragment) !== false) {
				return $row;
			}
		}

		return $kind === 'assoc' || $kind === 'row' ? [] : '';
	};

	$function(['id' => 1, 'panel_id' => $function, 'name' => $function, 'data' => '', 'alarm' => 'grey', 'height' => 'normal'], 7);

	foreach (array_reverse($GLOBALS['__test_db_calls']) as $call) {
		if (strpos($call['sql'], 'SET data = ?') !== false) {
			return (string) $call['params'][0];
		}
	}

	return '';
}

beforeEach(function () {
	$_SESSION['sess_user_id']         = 7;
	$_SESSION['intropage_login_opts'] = 1;
	$_SESSION['dashboard_id']         = 1;
	$GLOBALS['intropage_panel_library_stale'] = true;

	$GLOBALS['__test_config'] = ['dsstats_enable' => 'on', 'intropage_maint_plugin_days_before' => 0];
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__test_simple_perms'], $GLOBALS['__test_allowed_devices'], $GLOBALS['__test_enabled_plugins'], $GLOBALS['user_auth_realm_filenames']);

	$GLOBALS['__test_config']  = [];
	$GLOBALS['__test_request'] = [];
});

describe('a user who may see no device', function () {
	it('is told so by each device panel', function (string $function) {
		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [];

		expect(states_render($function))->toContain('intropage_state_denied');
	})->with([
		'alert_host', 'busiest_cpu', 'busiest_load', 'busiest_hdd', 'busiest_uptime', 'busiest_traffic',
		'busiest_interface_error', 'busiest_interface_util', 'graph_data_source', 'graph_host_template',
		'top5_ping', 'top5_availability', 'top5_polltime', 'top5_pollratio',
	]);
});

describe('a busiest panel without data', function () {
	it('waits for data in the shared empty state', function (string $function) {
		$GLOBALS['__test_simple_perms'] = true;

		// the data template exists, but DSStats holds no rows for it yet
		expect(states_render($function, ['FROM data_template' => ['id' => 1, 'name' => 'template']]))->toContain('intropage_state_empty');
	})->with(['busiest_load', 'busiest_hdd', 'busiest_uptime', 'busiest_interface_util']);
});

describe('a panel with nothing to show yet', function () {
	it('waits for data in the shared empty state', function (string $function, string $text) {
		$GLOBALS['__test_simple_perms']    = true;
		$GLOBALS['__test_enabled_plugins'] = ['mactrack' => true, 'syslog' => true, 'thold' => true];

		// the user holds the plugin realms the panels check
		$GLOBALS['user_auth_realm_filenames'] = ['mactrack_view_sites.php' => 120, 'thold_graph.php' => 130];

		expect(states_render($function))->toBe(intropage_panel_state('empty', $text));
	})->with([
		['alert_host', 'Waiting for data'],
		['analyse_ds_stats', 'Waiting for data'],
		['graph_host', 'Waiting for data'],
		['graph_thold', 'Waiting for data'],
		['mactrack_sites', 'No mactrack sites found'],
		['poller_stat', 'Waiting for data'],
		['poller_output_items', 'Waiting for data'],
		['plugin_syslog_devices', 'Waiting for data'],
		['boost_history', 'Waiting for data'],
		['cpuload', 'Waiting for data'],
		['extrem', 'Waiting for data'],
		['plugin_syslog', 'Waiting for data'],
		['plugin_syslog_levels', 'Waiting for data'],
		['top5_ping', 'Waiting for data'],
		['top5_availability', 'Waiting for data'],
		['top5_polltime', 'Waiting for data'],
		['top5_pollratio', 'Waiting for data'],
	]);
});

describe('a panel whose data source is unavailable', function () {
	it('says so while DSStats is disabled', function (string $function) {
		$GLOBALS['__test_config']['dsstats_enable'] = '';

		expect(states_render($function))->toContain('intropage_state_unavailable')
			->toContain('Panel needs DS stats enabled.');
	})->with(['analyse_ds_stats', 'busiest_cpu', 'busiest_load', 'busiest_hdd', 'busiest_traffic', 'busiest_interface_error', 'busiest_interface_util']);

	it('says so while its plugin is not enabled', function (string $function, string $text) {
		$GLOBALS['__test_enabled_plugins'] = [];

		expect(states_render($function))->toBe(intropage_panel_state('unavailable', $text));
	})->with([
		['mactrack', 'MacTrack Plugin not Installed/Running'],
		['mactrack_sites', 'MacTrack Plugin not Installed/Running'],
		['maint', 'Maint plugin is not installed/enabled'],
		['webseer', 'Plugin Webseer isn\'t installed or started'],
		['servcheck', 'Plugin Servcheck isn\'t installed or started'],
		['thold_event', 'Plugin Thold isn\'t installed or started'],
		['plugin_syslog', 'Syslog plugin not installed/running'],
		['plugin_syslog_levels', 'Syslog plugin not installed/running'],
		['plugin_syslog_devices', 'Syslog plugin is not enabled'],
	]);
});

describe('stored panel data', function () {
	it('shows a panel with no stored data yet in the empty state', function (string $type, string $hint) {
		$GLOBALS['__test_query'] = function ($kind, $sql) use ($type) {
			if ($kind === 'row' && strpos($sql, 'SELECT id, data, alarm') !== false) {
				return ['id' => 3, 'data' => '', 'alarm' => 'grey'];
			}

			if ($kind === 'row' && strpos($sql, 'FROM plugin_intropage_panel_data') !== false) {
				return ['id' => 3, 'panel_id' => $type, 'ts' => time(), 'refresh_interval' => 300, 'trend_interval' => 300, 'alarm' => 'grey', 'height' => 'normal'];
			}

			return $kind === 'assoc' || $kind === 'row' ? [] : '';
		};

		$data = get_panel_data(3, 7);

		expect($data['data'])->toBe(intropage_panel_state('empty', 'No data yet', $hint));
	})->with([
		// alert_host may be forced; analyse_db only updates from the poller
		['alert_host', 'Force an update, or wait for the next Cacti polling cycle.'],
		['analyse_db', 'This panel updates on the next Cacti polling cycle.'],
	]);
});
