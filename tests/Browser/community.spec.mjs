import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

async function login(page, locale, handle) {
    await page.goto((locale === 'bg' ? '/bg' : '') + '/community/login');
    await page.locator('#community-username').fill(handle);
    await page.locator('#community-password').fill('synthetic-only-password');
    await page.locator('form.community-form button[type=submit]').click();
    await expect(page.locator('form[action$="/community/logout"]')).toBeVisible();
}

async function accessibility(page) {
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(results.violations).toEqual([]);
}

test('localized contribution, private image, moderation and redacted public evidence', async ({ browser, baseURL }) => {
    const contributor = await browser.newContext({ baseURL, viewport: { width: 320, height: 900 } });
    const moderator = await browser.newContext({ baseURL, viewport: { width: 1440, height: 1000 } });
    const anonymous = await browser.newContext({ baseURL });
    try {
        const page = await contributor.newPage();
        await login(page, 'bg', 'e2e-contributor');
        await page.goto('/bg/map?filter=point&feature=n3138127430');
        await expect(page.locator('#pilot-map-ui')).toHaveAttribute('data-state', 'ready');
        await page.locator('#feature-details a[href*="/community/report/"]').click();
        await expect(page.locator('html')).toHaveAttribute('lang', 'bg');
        await expect(page.locator('form.community-form')).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
        await accessibility(page);
        await page.screenshot({ path: 'test-results/screenshots/community-report-320.png', fullPage: true });

        await page.locator('#attribute').selectOption('kerb-height');
        await page.locator('#value').fill('42');
        await page.locator('#observed-at').fill(new Date(Date.now() - 60000).toISOString().slice(0, 16));
        await page.locator('#photo').setInputFiles('var/community-browser-photo.png');
        await page.locator('input[name=photo_permission]').check();
        await page.locator('form.community-form button[type=submit]').click();
        await expect(page.locator('[data-evidence-state="pending"]')).toBeVisible();
        const id = new URL(page.url()).pathname.split('/').pop();
        expect(id).toMatch(/^[a-f0-9]{32}$/);
        const api = '/api/v1/reports/' + id;
        const photo = '/community/reports/' + id + '/photo';
        expect((await anonymous.request.get(api)).status()).toBe(404);
        expect((await anonymous.request.get(photo)).status()).toBe(404);
        expect((await anonymous.request.get(photo + '/private')).status()).toBe(404);
        expect((await contributor.request.get(photo + '/private')).status()).toBe(200);
        expect((await contributor.request.get('/community/moderation')).status()).toBe(403);

        const review = await moderator.newPage();
        await login(review, 'en', 'e2e-moderator');
        await review.goto('/community/moderation');
        await expect(review.locator('a[href="/community/reports/' + id + '"]')).toBeVisible();
        await review.locator('a[href="/community/reports/' + id + '"]').click();
        await expect(review.locator('img[src$="/photo/private"]')).toBeVisible();
        await accessibility(review);
        await review.screenshot({ path: 'test-results/screenshots/community-moderation-1440.png', fullPage: true });
        await review.locator('input[name=outcome][value=approved]').check();
        await review.locator('#reason').selectOption('reviewed');
        await review.locator('input[name=photo_visibility][value=redacted]').check();
        await review.locator('#masks').fill('60,30,80,60');
        await review.locator('input[name=privacy_reviewed]').check();
        await review.locator('form.community-form button[type=submit]').click();
        await expect(review.locator('[data-evidence-state="current"]')).toBeVisible();

        const result = await anonymous.request.get(api);
        expect(result.status()).toBe(200);
        expect(result.headers()['cache-control']).toContain('no-store');
        const evidence = await result.json();
        expect(evidence.value).toBe(42);
        expect(evidence.unit).toBe('mm');
        expect(evidence.field_verified).toBe(false);
        expect(evidence.has_photo).toBe(true);
        expect(evidence).not.toHaveProperty('author_id');
        expect(evidence).not.toHaveProperty('reviewer_id');
        expect(evidence).not.toHaveProperty('request_key');
        const derivative = await anonymous.request.get(photo);
        expect(derivative.status()).toBe(200);
        expect(derivative.headers()['content-type']).toBe('image/jpeg');
        expect(derivative.headers()['x-content-type-options']).toBe('nosniff');
        expect((await anonymous.request.get(photo + '/private')).status()).toBe(404);
        const publicPage = await anonymous.newPage();
        await publicPage.goto('/community/reports/' + id);
        await expect(publicPage.locator('img[src$="/photo"]')).toBeVisible();
        await expect(publicPage.locator('img[src$="/photo/private"]')).toHaveCount(0);

        await page.goto('/bg/community/reports/' + id);
        await expect(page.locator('a[href*="supersedes="]')).toBeVisible();
        await page.locator('form[action$="/community/logout"] button').click();
        await expect(page.locator('form[action$="/community/logout"]')).toHaveCount(0);
    } finally {
        await contributor.close();
        await moderator.close();
        await anonymous.close();
    }
});
