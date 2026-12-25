import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

/**
 * The chart on the page, in Chromium: shown on a wide block, and hidden on a narrow one and in forced
 * colors, where the list alone remains and nothing scrolls sideways.
 *
 * The markup is the block view's, with the classes `FlowchartBlockViewTest` reads from the rendered
 * view; the image is the reviewed drawing of `referral.json` and the list holds the long words of
 * `long-text.json`. Each hiding rule is also removed from the stylesheet, to prove the check fails
 * without it.
 */
const css = readFileSync('resources/front/flowchart.css', 'utf8');
const svg = readFileSync('tests/Fixtures/charts/referral.svg', 'utf8');
const longText = JSON.parse(readFileSync('tests/Fixtures/flowcharts/long-text.json', 'utf8'));

// The two hiding rules, as the stylesheet writes them, so a test can take one out
const containerRule = css.match(/@container aether-fc \(width < 600px\) \{[^}]*\}\s*\}/)?.[0];
const forcedRule = css.match(/@media \(forced-colors: active\) \{[^}]*\}\s*\}/)?.[0];

/**
 * Escapes text for HTML.
 *
 * @param {string} text The text.
 * @returns {string} The escaped text.
 */
function escape(text) {
    return text.replace(/[&<>"]/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[character]);
}

/**
 * Opens a page holding one block, styled by the given stylesheet.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} stylesheet The stylesheet.
 * @param {string} [column] The width of the column the block sits in, as CSS; the page's width when not given.
 */
async function show(page, stylesheet, column = 'auto') {
    const items = longText.steps.map((step) => `<li><p class="aether-fc__step-title">${escape(step.title ?? '')}</p><p class="aether-fc__details">${escape(step.details ?? '')}</p></li>`).join('');
    const src = `data:image/svg+xml;base64,${Buffer.from(svg).toString('base64')}`;
    await page.setContent(`<!doctype html><html><head><meta name="viewport" content="width=device-width"><style>${stylesheet}</style></head><body style="margin:0"><div style="width:${column}">
        <section class="aether-fc aether-fc--wide"><div class="col-12 aether-fc__inner">
            <h2 class="aether-fc__title"><span class="title">${escape(longText.block_heading ?? '')}</span></h2>
            <figure class="aether-fc__chart" aria-hidden="true"><img src="${src}" alt=""></figure>
            <ol class="aether-fc__steps">${items}</ol>
        </div></section></div></body></html>`);
    await page.locator('figure img').evaluate((image) => image.decode().catch(() => undefined));
}

/**
 * What the reader sees: whether the chart shows, and whether the page scrolls sideways.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @returns {Promise<{chart: boolean, scroll: boolean}>} The two answers.
 */
async function seen(page) {
    return page.evaluate(() => ({
        chart: document.querySelector('figure img').getBoundingClientRect().width > 0,
        scroll: document.documentElement.scrollWidth > document.documentElement.clientWidth,
    }));
}

test('finds both hiding rules in the stylesheet', () => {
    expect(containerRule).toContain('display: none');
    expect(forcedRule).toContain('display: none');
});

test('shows the chart on a wide block', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 800 });
    await show(page, css);

    expect(await seen(page)).toEqual({ chart: true, scroll: false });
});

test('hides the chart at 320 CSS pixels, with no sideways scroll', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await show(page, css);

    expect(await seen(page)).toEqual({ chart: false, scroll: false });
});

test('shows the chart at 320 CSS pixels once the container rule is removed', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await show(page, css.replace(containerRule, ''));

    expect((await seen(page)).chart).toBe(true);
});

test('hides the chart in a column narrower than 600 CSS pixels on a wide window', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 800 });
    await show(page, css, '500px');

    expect(await seen(page)).toEqual({ chart: false, scroll: false });
});

test('hides the chart on a wide block in forced colors', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 800 });
    await page.emulateMedia({ forcedColors: 'active' });
    await show(page, css);

    expect(await seen(page)).toEqual({ chart: false, scroll: false });
});

test('shows the chart in forced colors once the forced-colors rule is removed', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 800 });
    await page.emulateMedia({ forcedColors: 'active' });
    await show(page, css.replace(forcedRule, ''));

    expect((await seen(page)).chart).toBe(true);
});
