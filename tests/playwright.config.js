// @ts-check
const { defineConfig } = require('@playwright/test');

const useSystemChrome = !process.env.CI && process.platform === 'win32';

module.exports = defineConfig({
  testDir: '.',
  testMatch: ['ui/**/*.spec.js', 'api/**/*.spec.js'],
  timeout: 30000,
  expect: { timeout: 8000 },
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [
    ['list'],
    ['html', { outputFolder: 'playwright-report', open: 'never' }],
    ['junit', { outputFile: 'playwright-results.xml' }],
  ],
  use: {
    baseURL: process.env.CGV_BASE_URL || 'http://127.0.0.1:8000',
    headless: true,
    viewport: { width: 1366, height: 860 },
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
    ...(useSystemChrome ? { channel: 'chrome' } : {}),
  },
});
