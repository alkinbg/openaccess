import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: './tests/Browser',
    use: {
        baseURL: 'http://127.0.0.1:8090',
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
        reducedMotion: 'reduce',
    },
    reporter: 'line',
    workers: 2,
    retries: 0,
});
