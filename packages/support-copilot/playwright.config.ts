import { defineConfig, devices } from '@playwright/test';

// Browser tests of the built widget (resources/dist/widget.js). No PHP
// server: each test serves a page and answers the widget's requests itself.
export default defineConfig({
    testDir: 'tests/e2e',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? 'github' : 'list',
    use: { trace: 'off' },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
