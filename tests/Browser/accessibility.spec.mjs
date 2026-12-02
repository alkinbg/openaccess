import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

const pages = [
    '/', '/bg',
    '/preview/map', '/bg/preview/map',
    '/preview/route', '/bg/preview/route',
    '/preview/report', '/bg/preview/report',
];

for (const path of pages) {
    for (const width of [320, 1440]) {
        test(`${path} at ${width}px: reflow, semantics and accessibility scan`, async ({ page }) => {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(path);
            await expect(page.locator('h1')).toBeVisible();
            await expect(page.locator('html')).toHaveAttribute('lang', path.startsWith('/bg') ? 'bg' : 'en');
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
            const results = await new AxeBuilder({ page })
                .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
                .analyze();
            expect(results.violations).toEqual([]);

            if (path === '/' || path === '/bg/preview/map') {
                const name = path === '/' ? 'home-en' : 'map-bg';
                await page.screenshot({ path: `test-results/screenshots/${name}-${width}.png`, fullPage: true });
            }
        });
    }
}

test('keyboard skip link moves focus to the main content', async ({ page }) => {
    await page.goto('/');
    await page.keyboard.press('Tab');
    await expect(page.locator('.skip-link')).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.locator('main')).toBeFocused();
});

test('locale switch keeps the current page and map has an equivalent evidence list', async ({ page }) => {
    await page.goto('/preview/map');
    await page.locator('.languages a[hreflang="bg"]').click();
    await expect(page).toHaveURL(/\/bg\/preview\/map$/);
    await expect(page.locator('html')).toHaveAttribute('lang', 'bg');
    await page.locator('a[href="#evidence"]').click();
    await expect(page.locator('#evidence')).toBeFocused();
    await expect(page.locator('.evidence-list > li')).toHaveCount(4);
});

test('preview is usable with scripting disabled', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    try {
        const page = await context.newPage();
        await page.goto('http://127.0.0.1:8090/');
        await page.locator('.hero .button-primary').click();
        await expect(page.locator('#evidence .pilot-results > li')).toHaveCount(8);
        await expect(page.locator('#pilot-map')).toBeHidden();
    } finally {
        await context.close();
    }
});


test('mobile keyboard focus follows visual header order', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/bg');
    const order = await page.locator('.site-header a').evaluateAll((links) => links.map((link) => {
        const rect = link.getBoundingClientRect();
        return { x: rect.x, y: rect.y };
    }));
    for (let i = 1; i < order.length; i++) {
        const previous = order[i - 1];
        const current = order[i];
        expect(current.y >= previous.y - 2).toBeTruthy();
        if (Math.abs(current.y - previous.y) < 2) {
            expect(current.x).toBeGreaterThan(previous.x);
        }
    }
});
