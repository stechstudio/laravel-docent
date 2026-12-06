import { expect, test } from '@playwright/test';
import { expectNoSeriousAxeViolations, loginAs, logout, openAssistant, openWidget } from './helpers.js';

const panel = '[data-docent-contact] [role="dialog"]';

async function openContact(page) {
    await page.getByRole('button', { name: 'Contact support' }).click();
    const dialog = page.locator(panel);
    await expect(dialog).toBeVisible();

    return dialog;
}

/* Capture what the form posts while letting the real endpoint answer. */
function capturePosts(page) {
    const posts = [];
    page.on('request', (request) => {
        if (request.method() === 'POST' && new URL(request.url()).pathname === '/docs/_contact') posts.push(request.postDataJSON());
    });

    return posts;
}

async function fillForm(scope) {
    await scope.getByLabel('Name', { exact: true }).fill('Ada Lovelace');
    await scope.getByLabel('Email', { exact: true }).fill('ada@example.test');
    await scope.getByLabel('Subject', { exact: true }).fill('Missing invoice');
    await scope.getByLabel('Topic', { exact: true }).selectOption('billing');
    await scope.getByLabel('Message', { exact: true }).fill('Last month’s invoice never arrived.');
}

/* The server quietly drops anything sent sooner than `min_seconds` (3) after
 * the page loaded, and still answers "sent". Wait it out so these tests
 * exercise real delivery rather than the bot path. */
async function waitOutMinimumTime(page) {
    await page.waitForTimeout(3100);
}

test.beforeEach(async ({ page }) => {
    await page.goto('/docs/getting-started/quickstart');
    await page.evaluate(() => sessionStorage.clear());
});

test('the top bar opens the panel, Escape closes it, and focus comes back', async ({ page }) => {
    const button = page.getByRole('button', { name: 'Contact support' });
    const dialog = await openContact(page);

    await expect(dialog).toHaveAttribute('aria-modal', 'true');
    await expect(dialog.getByLabel('Name', { exact: true })).toBeFocused();
    await expectNoSeriousAxeViolations(page, { include: panel });

    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(button).toBeFocused();
});

test('server errors appear beside their fields and clear as the reader types', async ({ page }) => {
    const dialog = await openContact(page);
    await dialog.getByRole('button', { name: 'Send message' }).click();

    await expect(dialog.getByText('The subject field is required.')).toBeVisible();
    await expect(dialog.getByRole('alert')).toContainText('Please fix the highlighted fields.');
    await expect(dialog.getByLabel('Name', { exact: true })).toBeFocused();
    await expect(dialog.getByLabel('Name', { exact: true })).toHaveAttribute('aria-invalid', 'true');

    await dialog.getByLabel('Name', { exact: true }).fill('Ada');
    await expect(dialog.getByLabel('Name', { exact: true })).toHaveAttribute('aria-invalid', 'false');
});

test('a sent message shows a confirmation and carries the page it came from', async ({ page }) => {
    const posts = capturePosts(page);
    const dialog = await openContact(page);
    await fillForm(dialog);
    await waitOutMinimumTime(page);
    await dialog.getByRole('button', { name: 'Send message' }).click();

    await expect(dialog.getByRole('heading', { name: 'Message sent' })).toBeFocused();
    expect(posts).toHaveLength(1);
    expect(posts[0]).toMatchObject({
        name: 'Ada Lovelace',
        subject: 'Missing invoice',
        fields: { topic: 'billing' },
        mode: 'reader',
        page_slug: 'getting-started/quickstart',
        website: '',
    });
    expect(posts[0].page_url).toMatch(/\/docs\/getting-started\/quickstart$/);
    expect(posts[0].started).toBeTruthy();

    await dialog.getByRole('button', { name: 'Done' }).click();
    await expect(dialog).toBeHidden();

    // Reopening after a send starts a fresh message.
    await openContact(page);
    await expect(page.locator(panel).getByLabel('Subject', { exact: true })).toHaveValue('');
});

test('a draft survives a reload until it is sent', async ({ page }) => {
    const dialog = await openContact(page);
    await dialog.getByLabel('Message', { exact: true }).fill('Half-written thought');
    await page.waitForTimeout(400);
    await page.reload();

    const reopened = await openContact(page);
    await expect(reopened.getByLabel('Message', { exact: true })).toHaveValue('Half-written thought');
});

test('Escape closes the contact panel without closing the Assistant beneath it', async ({ page }) => {
    const assistant = await openAssistant(page);
    const dialog = await openContact(page);

    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(assistant).toBeVisible();
});

test('a signed-in reader is told where the reply goes instead of being asked', async ({ page }) => {
    await loginAs(page, 'member');
    await page.goto('/docs/getting-started/quickstart');

    const dialog = await openContact(page);
    await expect(dialog.getByText('We’ll reply to')).toBeVisible();
    await expect(dialog.getByLabel('Email', { exact: true })).toHaveCount(0);
    await expect(dialog.getByLabel('Subject', { exact: true })).toBeFocused();

    await logout(page);
});

test('the widget opens the form in the frame and reports the host page', async ({ page }) => {
    await page.goto('/');
    const posts = capturePosts(page);
    const frame = await openWidget(page);

    await frame.getByRole('button', { name: 'Contact support' }).click();
    const dialog = frame.locator('[data-docent-contact][role="dialog"]');
    await expect(dialog).toBeVisible();

    await fillForm(dialog);
    await waitOutMinimumTime(page);
    await dialog.getByRole('button', { name: 'Send message' }).click();
    await expect(dialog.getByRole('heading', { name: 'Message sent' })).toBeVisible();

    expect(posts[0]).toMatchObject({ mode: 'widget' });
    expect(posts[0].host_url).toMatch(/127\.0\.0\.1:8000\/$/);

    await dialog.getByRole('button', { name: 'Back to help' }).last().click();
    await expect(dialog).toBeHidden();
    await expect(frame.getByRole('searchbox', { name: 'Search documentation' })).toBeVisible();
});
