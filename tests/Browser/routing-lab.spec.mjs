import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

for (const [path, width] of [['/lab/routing', 1440], ['/bg/lab/routing', 320]]) {
    test('synthetic route laboratory at ' + width, async ({ page }) => {
        await page.setViewportSize({ width, height: 950 });
        await page.goto(path);
        await expect(page.locator('#routing-result')).toHaveAttribute('data-status', 'candidate');
        await expect(page.locator('[data-millimetres]')).toHaveAttribute('data-millimetres', '240000');
        await expect(page.locator('[data-unknown-mm]')).toHaveAttribute('data-unknown-mm', '0');
        await page.locator('#scenario').selectOption('unknown-only');
        await page.locator('.routing-form button').click();
        await expect(page.locator('#routing-result')).toHaveAttribute('data-status', 'no-route');
        await page.locator('input[name=mode][value=exploratory]').check();
        await page.locator('.routing-form button').click();
        await expect(page.locator('[data-unknown-mm]')).toHaveAttribute('data-unknown-mm', '20000');
        await expect(page.locator('.routing-uncertainty').first()).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        const results = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(results.violations).toEqual([]);
        await page.screenshot({ path: 'test-results/screenshots/routing-lab-' + width + '.png', fullPage: true });
        await page.locator('#scenario').selectOption('closure');
        await page.locator('.routing-form button').click();
        await expect(page.locator('#routing-result')).toHaveAttribute('data-status', 'no-route');
        const other = path.startsWith('/bg') ? 'en' : 'bg';
        await page.locator('.languages a[hreflang="' + other + '"]').click();
        await expect(page.locator('html')).toHaveAttribute('lang', other);
        await expect(page.locator('#routing-result')).toHaveAttribute('data-status', 'no-route');
        expect(new URL(page.url()).searchParams.get('scenario')).toBe('closure');
        expect(new URL(page.url()).searchParams.get('mode')).toBe('exploratory');
    });
}

test('synthetic routing works without JavaScript', async ({ browser, baseURL }) => {
    const context = await browser.newContext({ baseURL, javaScriptEnabled: false });
    try {
        const page = await context.newPage();
        await page.goto('/lab/routing');
        await page.locator('#scenario').selectOption('downhill');
        await page.locator('.routing-form button').click();
        await expect(page.locator('#routing-result')).toHaveAttribute('data-status', 'no-route');
        await page.locator('#routing-profile').selectOption('stroller');
        await page.locator('.routing-form button').click();
        await expect(page.locator('#routing-result')).toHaveAttribute('data-status', 'candidate');
        await expect(page.locator('[data-millimetres]')).toHaveAttribute('data-millimetres', '30000');
    } finally {
        await context.close();
    }
});
