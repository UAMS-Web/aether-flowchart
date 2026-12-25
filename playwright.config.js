import { defineConfig, devices } from '@playwright/test';

// The browser checks: `chart.spec.js` draws the charts with `tests/browser/draw.php` and measures
// every title and label against its shape in Chromium (UAMS-Web/aether-flowchart#12);
// `page.spec.js` checks where the page shows the chart and where it hides it (#13), and
// `a11y.spec.js` renders every fixture through the block view with `tests/browser/render.php` and
// checks it with axe-core against WCAG 2.2 A and AA on every background (#14). The chain's
// `browser-tests` job runs `npm run test:browser`.
export default defineConfig({
    testDir: 'tests/browser',
    forbidOnly: !!process.env.CI,
    reporter: process.env.CI ? 'list' : 'line',
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
