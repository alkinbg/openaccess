import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

for (const [path, width] of [['/map', 1440], ['/bg/map', 320]]) {
    test('real pilot map ' + path + ' at ' + width, async ({ page }) => {
        await page.setViewportSize({ width, height: 950 });
        const outside = [];
        page.on('request', request => {
            if (!request.url().startsWith('http://127.0.0.1:8090/')) outside.push(request.url());
        });
        await page.goto(path);
        await expect(page.locator('#pilot-map-ui')).toHaveAttribute('data-state', 'ready');
        await expect(page.locator('#pilot-map')).toBeVisible();
        await expect(page.locator('#pilot-map .leaflet-overlay-pane svg').first()).toBeVisible();
        // A painted horizontal or vertical SVG path can have a zero-height/width
        // geometry box. Test a visible vector rather than an arbitrary source ID.
        await expect(page.locator('#pilot-map .leaflet-overlay-pane path:visible').first()).toBeVisible();
        expect(await page.locator('#pilot-map .leaflet-overlay-pane path').count()).toBeGreaterThan(1000);
        await expect(page.locator('.pilot-results > li')).toHaveCount(8);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        expect(outside).toEqual([]);
        const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(results.violations).toEqual([]);
        await page.screenshot({ path: 'test-results/screenshots/pilot-' + width + '.png', fullPage: true });
        await page.locator('#pilot-zoom-in').click();
        await page.locator('#pilot-reset').click();
        await page.locator('.pilot-results .pilot-detail-link').first().click();
        await expect(page.locator('#feature-details')).toBeVisible();
        await expect(page.locator('#pilot-map-ui')).toHaveAttribute('data-state', 'ready');
        await expect(page.locator('#pilot-map-selection')).toBeVisible();
        await page.locator('#pilot-selection-clear').click();
        await expect(page.locator('#pilot-map-selection')).toBeHidden();
        await expect(page.locator('#pilot-map')).toBeFocused();
    });
}

test('map data failure preserves text alternative', async ({ page }) => {
    await page.route('**/api/v1/map/features?**', route => route.fulfill({ status: 503, body: '{}' }));
    await page.goto('/map');
    await expect(page.locator('#pilot-map-ui')).toHaveAttribute('data-state', 'error');
    await expect(page.locator('#pilot-map')).toBeHidden();
    await expect(page.locator('.pilot-results > li')).toHaveCount(8);
    await page.locator('.pilot-pagination a').last().click();
    await expect(page.locator('.pilot-pagination-summary')).toContainText('page 2');
});

test('changing language preserves the selected source object and text list state', async ({ page }) => {
    await page.goto('/map?profile=overview&filter=road_context&page=4&feature=n3138127430');
    await expect(page.locator('#pilot-map-ui')).toHaveAttribute('data-state', 'ready');
    await expect(page.locator('#pilot-map-selection')).toContainText('n3138127430');
    const originalItems = await page.locator('.pilot-results > li').evaluateAll(items => items.map(item => item.dataset.featureId));
    for (const locale of ['bg', 'en']) {
        await page.locator('.languages a[hreflang="' + locale + '"]').click();
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
        await expect(page.locator('#pilot-map-ui')).toHaveAttribute('data-state', 'ready');
        await expect(page.locator('#feature-details')).toContainText('n3138127430');
        await expect(page.locator('#pilot-map-selection')).toContainText('n3138127430');
        const url = new URL(page.url());
        expect(url.pathname).toBe(locale === 'bg' ? '/bg/map' : '/map');
        expect(url.searchParams.get('profile')).toBe('overview');
        expect(url.searchParams.get('filter')).toBe('road_context');
        expect(url.searchParams.get('page')).toBe('4');
        expect(url.searchParams.get('feature')).toBe('n3138127430');
        expect(await page.locator('.pilot-results > li').evaluateAll(items => items.map(item => item.dataset.featureId))).toEqual(originalItems);
    }
});
