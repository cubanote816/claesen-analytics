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

// CLA-905 follow-up (mailbox 056): «Create & create another» is a Livewire request, not a page load, so
// the new form must keep the terrain(s) and start at that terrain's centre (not at the 46 km away default).
// WRITTEN, NOT RUN in a browser by the agent that added it.
const DEFAULT_CENTRE_LABEL = '51.163500, 5.164000';

async function moveThePin(page: Page): Promise<string> {
    const map = page.locator('.fieldops-structure-location-picker__map');
    await expect(map.locator('.leaflet-marker-icon')).toBeVisible();
    const before = await pinLabel(page);
    const box = (await map.boundingBox())!;
    await page.mouse.click(box.x + box.width * 0.25, box.y + box.height * 0.25);
    await expect.poll(() => pinLabel(page)).not.toBe(before);
    // Give the 350 ms poller and the Livewire commit hook time to run.
    await page.waitForTimeout(1000);

    return pinLabel(page);
}

async function pickFirstTerrainInTheSelect(page: Page) {
    // Filament's searchable multi select: open the «Terrains» field and take its first option.
    const field = page.locator('.fi-fo-field').filter({ hasText: /terrains|terreinen|terrenos|terrains/i }).first();
    await field.locator('button, input').first().click();
    await page.locator('[role=option]').first().click();
}

test('create & create another keeps the terrain and starts the next pin at that terrain centre', async ({ page }) => {
    await login(page);

    await page.goto(createUrl());
    const map = page.locator('.fieldops-structure-location-picker__map');
    await expect(map.locator('.leaflet-marker-icon')).toBeVisible();
    const terrainCentre = await pinLabel(page);
    expect(terrainCentre).not.toBe(DEFAULT_CENTRE_LABEL);

    const moved = await moveThePin(page);
    expect(moved).not.toBe(terrainCentre);

    await page.locator('select').first().selectOption({ index: 1 }).catch(() => {});
    await page.locator('button[type=submit]', { hasText: /create|aanmaken|crear|créer/i }).first().click().catch(() => {});
    await page.getByRole('button', { name: /create & create another|nog een|crear y|créer et/i }).first().click();

    // No redirect: the same Livewire page with a new, empty form.
    await page.waitForTimeout(2000);
    expect(page.url()).toContain('/structures/create');

    // The terrain was kept and the pin started at its centre, not at the default centre and not where pole 1 was.
    await expect.poll(() => pinLabel(page)).toBe(terrainCentre);
    expect(await pinLabel(page)).not.toBe(DEFAULT_CENTRE_LABEL);
    expect(await pinLabel(page)).not.toBe(moved);
    // The «Terrains» field still shows a selected terrain (its badge is not empty).
    await expect(page.locator('.fi-fo-field').filter({ hasText: /terrains|terreinen|terrenos/i }).first().locator('.fi-badge, .fi-select-input-value-badge')).not.toHaveCount(0);
});

test('picking the first terrain moves a pin that was not moved, and leaves a moved one alone', async ({ page }) => {
    await login(page);

    // /structures/create without a terrain starts at the default centre.
    await page.goto('/structures/create');
    const map = page.locator('.fieldops-structure-location-picker__map');
    await expect(map.locator('.leaflet-marker-icon')).toBeVisible();
    await page.waitForTimeout(1000);
    expect(await pinLabel(page)).toBe(DEFAULT_CENTRE_LABEL);

    await pickFirstTerrainInTheSelect(page);
    await expect.poll(() => pinLabel(page), { timeout: 10_000 }).not.toBe(DEFAULT_CENTRE_LABEL);

    // Once the user moved the pin, a later terrain change does not touch it.
    const moved = await moveThePin(page);
    await pickFirstTerrainInTheSelect(page).catch(() => {});
    await page.waitForTimeout(1500);
    expect(await pinLabel(page)).toBe(moved);
});

test('the location picker never raises «Maximum call stack size exceeded»', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => {
        if (message.type() === 'error') {
            errors.push(message.text());
        }
    });

    await login(page);
    await page.goto(createUrl());
    await expect(page.locator('.fieldops-structure-location-picker__map .leaflet-marker-icon')).toBeVisible();
    await moveThePin(page);
    await page.waitForTimeout(1500);

    expect(errors.filter((message) => /Maximum call stack size exceeded|RangeError/i.test(message))).toEqual([]);
});
