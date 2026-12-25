// cspell:ignore tspan
import { execFileSync } from 'node:child_process';
import { mkdtempSync, readdirSync, readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import { overflows } from './overflow.js';

/**
 * The chart drawn in PHP, measured in Chromium: no title or label reaches outside its shape.
 *
 * The PHP side estimates text widths from Arial's metrics; this is where the estimate meets a real
 * text layout. The planted case proves the measurement can fail.
 */
// Draw the charts when the file loads, so the list of tests is known when Playwright collects them;
// `PHP` names the binary where `php` on the path is a shell script Node cannot start (Herd on Windows)
const dir = mkdtempSync(join(tmpdir(), 'aether-flowchart-charts-'));
execFileSync(process.env.PHP ?? 'php', ['tests/browser/draw.php', dir], { stdio: ['ignore', 'ignore', 'inherit'] });
const charts = readdirSync(dir).filter((file) => file.endsWith('.svg')).sort();

/**
 * Opens a page holding one SVG.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} svg The SVG.
 */
async function show(page, svg) {
    await page.setContent(`<!doctype html><html><body style="margin:0">${svg}</body></html>`);
}

test('draws every chart the setup promised', () => {
    // The valid fixtures, the stress chart and the accents chart
    expect(charts).toEqual(expect.arrayContaining(['simple.svg', 'decision.svg', 'referral.svg', 'loop.svg', 'limits.svg', 'stress-wide.svg', 'accents.svg']));
    expect(charts.length).toBeGreaterThanOrEqual(9);
});

test('sets text in a font with Arial\'s widths', async ({ page }) => {
    // Ten capital Ws at 100px are 9440 thousandths of an em wide in Arial and its metric twins
    await show(page, '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="200"><text id="t" x="0" y="120" font-family="Arial, Helvetica, sans-serif" font-size="100">WWWWWWWWWW</text></svg>');
    const width = await page.evaluate(() => document.getElementById('t').getBBox().width);
    expect(width).toBeGreaterThan(944 * 0.97);
    expect(width).toBeLessThan(944 * 1.03);
});

for (const chart of charts) {
    test(`keeps every title and label of ${chart} inside its shape`, async ({ page }) => {
        await show(page, readFileSync(join(dir, chart), 'utf8'));
        const result = await page.evaluate(overflows);
        expect(result.lines).toBeGreaterThan(0);
        expect(result.overflows).toEqual([]);
    });
}

test('reports a planted label too long for its shape', async ({ page }) => {
    // Widen one line of the simple chart's first title past its box, as a bad estimate would
    const svg = readFileSync(join(dir, 'simple.svg'), 'utf8').replace(/(<g class="step">.*?<tspan[^>]*>)([^<]*)/, `$1$2${'W'.repeat(30)}`);
    await show(page, svg);
    const result = await page.evaluate(overflows);
    expect(result.overflows).toHaveLength(1);
    expect(result.overflows[0]).toContain('WWWW');
});
