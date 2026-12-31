import { expect, test, type Page } from '@playwright/test';

// CLA-905 (022 F3): the next pole must NOT start where the previous one was placed.
//
// Needs a running backoffice (Sail, E2E_BASE_URL, default http://localhost:8001) and
// a throw-away admin plus a terrain to attach the pole to:
//   E2E_USER, E2E_PASSWORD, E2E_TERRAIN_ID
// It creates one structure in that (local) database. Never point it at production.
const user = process.env.E2E_USER;
const password = process.env.E2E_PASSWORD;
const terrainId = process.env.E2E_TERRAIN_ID;

test.skip(!user || !password || !terrainId, 'E2E_USER, E2E_PASSWORD and E2E_TERRAIN_ID are required');

const createUrl = () => `/structures/create?terrain_ids[0]=${terrainId}`;

async function login(page: Page) {
    await page.goto('/login');
    await page.locator('input[type=email]').fill(user!);
    await page.locator('input[type=password]').fill(password!);
    await page.locator('button[type=submit]').click();
    await page.waitForURL((url) => !url.pathname.includes('/login'));
}

async function pinLabel(page: Page): Promise<string> {
    const pill = page.locator('.fieldops-structure-location-picker__coords-pill');
    await expect(pill).not.toHaveText('');

    return (await pill.innerText()).trim();
}

test('a second pole does not start where the previous one was placed', async ({ page }) => {
    await login(page);

    await page.goto(createUrl());
    const map = page.locator('.fieldops-structure-location-picker__map');
    await expect(map.locator('.leaflet-marker-icon')).toBeVisible();
    const initial = await pinLabel(page);

    // Move the pin by clicking away from the centre of the map.
    const box = (await map.boundingBox())!;
    await page.mouse.click(box.x + box.width * 0.25, box.y + box.height * 0.25);
    await expect.poll(() => pinLabel(page)).not.toBe(initial);
    const moved = await pinLabel(page);

    // Give the 350 ms poller and the Livewire commit hook time to run.
    await page.waitForTimeout(1000);

    await page.locator('select').first().selectOption({ index: 1 }).catch(() => {});
    await page.locator('button[type=submit]', { hasText: /create|aanmaken|crear|créer/i }).first().click();
    await page.waitForURL(/\/structures\/\d+/);

    // Reopen create for the same terrain: the pin must be back at the default, not at the previous pole.
    await page.goto(createUrl());
    await expect(map.locator('.leaflet-marker-icon')).toBeVisible();
    await page.waitForTimeout(1000);

    expect(await pinLabel(page)).toBe(initial);
    expect(await pinLabel(page)).not.toBe(moved);
});

// 022 F3 / 025 point 3: a create rejected by a validation error is NOT a new page load. The
// component stays mounted, so the pin must stay where the user put it (and nothing is cleared).
test('the pin stays where it was moved when the create is rejected by a validation error', async ({ page }) => {
    await login(page);

    await page.goto(createUrl());
    const map = page.locator('.fieldops-structure-location-picker__map');
    await expect(map.locator('.leaflet-marker-icon')).toBeVisible();
    const initial = await pinLabel(page);

    const box = (await map.boundingBox())!;
    await page.mouse.click(box.x + box.width * 0.25, box.y + box.height * 0.25);
    await expect.poll(() => pinLabel(page)).not.toBe(initial);
    const moved = await pinLabel(page);

    // Let the 350 ms poller and the Livewire commit hook run before submitting.
    await page.waitForTimeout(1000);

    // Submit with the required structure type left empty: validation must reject it, no redirect.
    await page.locator('button[type=submit]', { hasText: /create|aanmaken|crear|créer/i }).first().click();
    await expect(page.locator('.fi-fo-field-wrp-error-message, [data-validation-error]').first()).toBeVisible();
    expect(page.url()).toContain('/structures/create');

    // The pin did not jump back to the default nor anywhere else, also after the poller and commit hook ran again.
    await page.waitForTimeout(1500);
    expect(await pinLabel(page)).toBe(moved);
    await expect(map.locator('.leaflet-marker-icon')).toBeVisible();
});
