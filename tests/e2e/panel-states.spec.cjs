/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';

/*
 * The shared panel states (no data, no permission, data source unavailable,
 * error, loading) in every theme: their text stays readable, and every card
 * has the same header height and body padding. The fixture is the output of
 * intropage_panel_state() (tests/Unit/PanelStateTest.php writes and checks it).
 */

const { test, expect } = require('@playwright/test');
const { existsSync, readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { addServedCss, elementContrast, preparePalette, serveFixtures } = require('./theme-helpers.cjs');

const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');

const themes = ['classic', 'cacti', 'modern', 'dark', 'paper-plane', 'carrot', 'deepness', 'hollyberry', 'paw', 'raspberry', 'sunrise']
	.map(theme => ({ theme }))
	.concat([{ theme: 'midwinter', palette: 'dark' }, { theme: 'midwinter', palette: 'light' }])
	.filter(({ theme }) => existsSync(resolve(core, `include/themes/${theme}/main.css`)));

serveFixtures(test, 'panel-states.test', root, core);

for (const { theme, palette } of themes) {
	const name = theme + (palette ? '-' + palette : '');

	test(`${name} panel states read the same and the cards share their spacing`, async ({ page }) => {
		await page.setViewportSize({ width: 1140, height: 900 });
		await page.setContent(readFileSync(resolve(root, 'tests/fixtures/Ui/panel-states.html'), 'utf8'));
		await preparePalette(page, palette);
		for (const file of [
			resolve(core, `include/themes/${theme}/jquery-ui.css`), resolve(core, `include/themes/${theme}/main.css`),
			resolve(core, 'include/css/cards.css'), resolve(root, 'css/cards.css'), resolve(root, 'css/common.css'),
			resolve(root, `css/${theme}.css`),
		]) {
			await addServedCss(page, 'panel-states.test', root, core, file);
		}
		if (palette) await expect(page.locator('body')).toHaveCSS('opacity', '1');

		await expect(page.locator('.intropage_state')).toHaveCount(5);

		// Every state is centred in its card, and its text is readable.
		for (const state of await page.locator('.intropage_state').all()) {
			await expect(state).toHaveCSS('display', 'flex');
			await expect(state).toHaveCSS('align-items', 'center');
		}

		for (const text of await page.locator('.intropage_state_text, .intropage_state_hint').all()) {
			const contrast = await text.evaluate(elementContrast);
			expect.soft(contrast.ratio, `${await text.innerText()} (${contrast.foreground})`).toBeGreaterThanOrEqual(4.5);
		}

		// Unavailable and error tint their icon; the others keep the text colour.
		await expect(page.locator('.intropage_state_unavailable .intropage_state_icon')).toHaveCSS('opacity', '1');
		await expect(page.locator('.intropage_state_error .intropage_state_icon')).toHaveCSS('opacity', '1');
		await expect(page.locator('.intropage_state_empty .intropage_state_icon')).toHaveCSS('opacity', '0.6');

		// One header height and one body padding for every card in the theme.
		const spacing = await page.locator('.panel_wrapper').evaluateAll(wrappers => wrappers.map(wrapper => {
			const header = getComputedStyle(wrapper.querySelector('.ccCardHeader'));
			const body = getComputedStyle(wrapper.querySelector('.panel_data'));

			return [header.minHeight, body.paddingTop, body.paddingRight, body.paddingBottom, body.paddingLeft].join(' ');
		}));

		expect(new Set(spacing).size).toBe(1);
		expect(spacing[0]).toBe('34px 6px 12px 10px 12px');
	});
}
