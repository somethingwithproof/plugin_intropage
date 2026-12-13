<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Every panel shows "no data", "no permission", "data source unavailable",
 * errors and loading through intropage_panel_state(), so they look and read
 * the same. This test also writes the browser fixture the theme spec
 * (tests/e2e/panel-states.spec.cjs) styles.
 */

require_once __DIR__ . '/../../includes/functions.php';

describe('intropage_panel_state', function () {
	it('gives each state its icon, role and default message', function (string $state, string $icon, string $role, string $text) {
		expect(intropage_panel_state($state))->toBe("<div class='intropage_state intropage_state_" . $state . "' role='" . $role . "'>"
			. "<i class='intropage_state_icon fa " . $icon . "' aria-hidden='true'></i>"
			. "<p class='intropage_state_text'>" . $text . '</p></div>');
	})->with([
		['empty', 'fa-inbox', 'status', 'No data to show'],
		['denied', 'fa-lock', 'status', 'You do not have permission to see this'],
		['unavailable', 'fa-plug', 'status', 'The data source for this panel is unavailable'],
		['error', 'fa-exclamation-triangle', 'alert', 'The panel could not be loaded'],
		['loading', 'fa-spinner fa-spin', 'status', 'Loading'],
	]);

	it('shows an unknown state as empty', function () {
		expect(intropage_panel_state('surprise'))->toBe(intropage_panel_state('empty'));
	});

	it('escapes the message, hint and link it is given', function () {
		$html = intropage_panel_state('unavailable', '<b>Down</b>', 'Try "later"', ['url' => "/x?a=1&b='2'", 'text' => '<i>Fix</i>']);

		expect($html)->toContain("<p class='intropage_state_text'>&lt;b&gt;Down&lt;/b&gt;</p>")
			->and($html)->toContain("<p class='intropage_state_hint'>Try &quot;later&quot;</p>")
			->and($html)->toContain("<a class='pic' href='/x?a=1&amp;b=&apos;2&apos;'>&lt;i&gt;Fix&lt;/i&gt;</a>")
			->and($html)->not->toContain('<b>');
	});

	it('leaves out a link without both a url and a text', function () {
		expect(intropage_panel_state('empty', 'x', '', ['url' => '/y']))->not->toContain('<a ');
	});
});

describe('intropage_dsstats_state', function () {
	it('links a console user to the DSStats settings', function () {
		$html = intropage_dsstats_state(true);

		expect($html)->toContain('intropage_state_unavailable')
			->and($html)->toContain('Panel needs DS stats enabled.')
			->and($html)->toContain("href='/cacti/settings.php?tab=data'>Please enable and configure DS stats</a>");
	});

	it('asks other users to ask an administrator', function () {
		$html = intropage_dsstats_state(false);

		expect($html)->toContain("<p class='intropage_state_hint'>Ask admin to enable DS stats</p>")
			->and($html)->not->toContain('settings.php');
	});
});

it('keeps the panel states browser fixture in step with the helper', function () {
	$cards = [
		['Bottom Ping', 'grey', intropage_panel_state('empty', 'No data yet', 'Force an update, or wait for the next Cacti polling cycle.')],
		['Host alerts', 'grey', intropage_panel_state('denied', 'You don\'t have permissions to any hosts')],
		['Busiest CPU', 'grey', intropage_dsstats_state(true)],
		['Degraded Devices', 'red', intropage_panel_state('error', 'Error reading new data')],
		['Site Map', 'grey', intropage_panel_state('loading', '', 'Filtered by Site: Prague')],
		['Poller Information', 'green', '<table class="cactiTable"><tr><td>Pollers: 1</td></tr></table>'],
	];

	$items = '';

	foreach ($cards as [$name, $alarm, $data]) {
		$items .= "\t\t\t" . '<li class="panel_1_1 grid_item"><div class="panel_wrapper"><header class="ccCardHeader color_' . $alarm . '"><h2 class="ccTitle">'
			. html_escape($name) . '</h2></header><div class="panel_data ccCardBody">' . $data . "</div></div></li>\n";
	}

	$html = "<!DOCTYPE html>\n<html lang=\"en\">\n<head><meta charset=\"utf-8\"><title>Panel states fixture</title></head>\n<body>\n"
		. "\t<main style=\"padding:20px;max-width:1080px;margin:auto\">\n"
		. "\t\t<ul id=\"panel_container\" class=\"container_col_3\">\n" . $items . "\t\t</ul>\n"
		. "\t</main>\n</body>\n</html>\n";

	$file = __DIR__ . '/../fixtures/Ui/panel-states.html';

	if (getenv('UPDATE_STATE_FIXTURE') === '1') {
		file_put_contents($file, $html);
	}

	expect(file_exists($file))->toBeTrue('generate it with UPDATE_STATE_FIXTURE=1')
		->and(file_get_contents($file))->toBe($html);
});
