import { execFileSync } from 'node:child_process';
import { mkdtempSync, readdirSync, readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

/**
 * The block as a page prints it, checked against WCAG 2.2 A and AA in Chromium (UAMS-Web/aether-flowchart#14).
 *
 * `tests/browser/render.php` prints every fixture that passes the checks through the block view
 * on the White, Gray and Auto backgrounds. Each page is checked by axe at full width and at 320
 * CSS pixels, for sideways scrolling at 320 pixels, and with the text spacing of WCAG 1.4.12.
 * The planted cases prove each check can fail: a low-contrast stylesheet, a fixed-width element
 * and a clipped box.
 */
// Render the pages when the file loads, so the list of tests is known when Playwright collects them;
// `PHP` names the binary where `php` on the path is a shell script Node cannot start (Herd on Windows)
const dir = mkdtempSync(join(tmpdir(), 'aether-flowchart-pages-'));
execFileSync(process.env.PHP ?? 'php', ['tests/browser/render.php', dir], { stdio: ['ignore', 'ignore', 'inherit'] });
const pages = readdirSync(dir).filter((file) => file.endsWith('.html')).sort();
const css = readFileSync('resources/front/flowchart.css', 'utf8');

// Every WCAG 2.0, 2.1 and 2.2 rule at levels A and AA
const tags = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22a', 'wcag22aa'];

// The text spacing WCAG 1.4.12 says a reader may set, with nothing lost or overlapping
const spacing = '* { line-height: 1.5 !important; letter-spacing: 0.12em !important; word-spacing: 0.16em !important; } p { margin-bottom: 2em !important; }';

// The page's address; nothing is fetched from the network, every request is answered here
const origin = 'http://flowchart.test';

/**
 * Opens one rendered block on a page, the way a site prints it, with the add-on's stylesheet.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} file The rendered block's file.
 * @param {string} [extra] More CSS, after the add-on's stylesheet.
 */
async function open(page, file, extra = '') {
    const block = readFileSync(join(dir, file), 'utf8');
    await page.route('**/*', (route) => {
        const url = route.request().url();
        if (url === `${origin}/`) {
            return route.fulfill({
                contentType: 'text/html',
                body: `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Flowchart</title></head><body style="margin:0"><main>${block}</main><style>${extra}</style></body></html>`,
            });
        }
        if (url === `${origin}/vendor/aether-flowchart/css/flowchart.css`) {
            return route.fulfill({ contentType: 'text/css', body: css });
        }

        // A data URL is never routed; anything else is a request the page should not make
        return route.abort();
    });
    await page.goto(`${origin}/`);
    await expect(page.locator('.aether-fc__steps')).toBeVisible();
}

/**
 * The axe violations on the page, as rule ids and the elements each one names.
 *
 * Text whose contrast axe could not measure is counted as a violation too, so a pass
 * cannot rest on text axe left unchecked.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @returns {Promise<Array<{id: string, targets: string[]}>>} The violations.
 */
async function violations(page) {
    const results = await new AxeBuilder({ page }).withTags(tags).analyze();
    const unmeasured = results.incomplete.filter((result) => result.id === 'color-contrast');
    return [...results.violations, ...unmeasured].map((violation) => ({ id: violation.id, targets: violation.nodes.map((node) => node.target.join(' ')) }));
}

/**
 * What the reader loses: whether the page scrolls sideways, and which boxes in the block cut their text off.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @returns {Promise<{scroll: boolean, clipped: string[]}>} The two answers.
 */
async function lost(page) {
    return page.evaluate(() => ({
        scroll: document.documentElement.scrollWidth > document.documentElement.clientWidth,
        clipped: [...document.querySelectorAll('.aether-fc *')].filter((element) => {
            const style = getComputedStyle(element);
            const clips = style.overflowX !== 'visible' || style.overflowY !== 'visible';
            return clips && (element.scrollWidth > element.clientWidth + 1 || element.scrollHeight > element.clientHeight + 1);
        }).map((element) => element.className || element.tagName),
    }));
}

test('renders every fixture that passes its checks on all three backgrounds', () => {
    // Seven fixtures pass the checks; invalid.json and only-loop.json print nothing
    expect(pages.length).toBe(21);
    for (const background of ['bg-white', 'bg-gray', 'bg-auto']) {
        expect(pages).toContain(`referral.${background}.html`);
    }
});

for (const file of pages) {
    for (const width of [1280, 320]) {
        test(`finds no WCAG A or AA violation in ${file} at ${width} CSS pixels`, async ({ page }) => {
            await page.setViewportSize({ width, height: 900 });
            await open(page, file);

            expect(await violations(page)).toEqual([]);
            expect((await lost(page)).scroll).toBe(false);
        });
    }

    test(`loses no text in ${file} with WCAG text spacing at 320 CSS pixels`, async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 900 });
        await open(page, file, spacing);

        expect(await lost(page)).toEqual({ scroll: false, clipped: [] });
    });
}

test('hides the chart in forced colors and finds no violation there (referral.json)', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.emulateMedia({ forcedColors: 'active' });
    await open(page, 'referral.bg-white.html');

    expect(await page.locator('.aether-fc__chart').isHidden()).toBe(true);
    expect(await violations(page)).toEqual([]);
});

test('reports a color-contrast violation for planted low-contrast details', async ({ page }) => {
    // #b0b0b0 on white is about 2.2:1, under the 4.5:1 that body text needs
    await page.setViewportSize({ width: 1280, height: 900 });
    await open(page, 'referral.bg-white.html', '.aether-fc .aether-fc__details { color: #b0b0b0; }');

    expect((await violations(page)).map((violation) => violation.id)).toContain('color-contrast');
});

test('reports sideways scrolling for a planted element wider than 320 CSS pixels', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await open(page, 'referral.bg-white.html', '.aether-fc .aether-fc__step-title { width: 400px; }');

    expect((await lost(page)).scroll).toBe(true);
});

test('reports a planted box that cuts its text off under WCAG text spacing', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await open(page, 'referral.bg-white.html', `${spacing} .aether-fc .aether-fc__step-title { height: 1em; overflow: hidden; }`);

    expect((await lost(page)).clipped).toContain('aether-fc__step-title');
});
