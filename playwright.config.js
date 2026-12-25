import { defineConfig, devices } from '@playwright/test';

// The browser check for the chart drawn in PHP (UAMS-Web/aether-flowchart#12): the spec draws the
// charts with `tests/browser/draw.php` and measures every title and label against its shape in
// Chromium. The chain's `browser-tests` job runs `npm run test:browser`.
export default defineConfig({
    testDir: 'tests/browser',
    forbidOnly: !!process.env.CI,
    reporter: process.env.CI ? 'list' : 'line',
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
