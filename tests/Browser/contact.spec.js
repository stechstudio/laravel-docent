import { expect, test } from '@playwright/test';
import { askQuestion, expectNoSeriousAxeViolations, loginAs, logout, openAssistant, openSearch, openWidget, searchDialog } from './helpers.js';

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
        if (request.method() === 'POST' && new URL(request.url()).pathname === '/docs/_contact') {
            posts.push({ ...request.postDataJSON(), sentAt: Date.now() });
        }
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
    await page.goto('/docs/getting-started/quickstart');
    const loadedAt = Date.now();
    const posts = capturePosts(page);
    const dialog = await openContact(page);
    await fillForm(dialog);
    await dialog.getByRole('button', { name: 'Send message' }).click();

    await expect(dialog.getByRole('heading', { name: 'Message sent' })).toBeFocused();
    expect(posts).toHaveLength(1);
    expect(posts[0]).toMatchObject({
        name: 'Ada Lovelace',
        subject: 'Missing invoice',
        fields: { topic: 'billing' },
        mode: 'reader',
        page_slug: 'getting-started/quickstart',
        docent_contact_ref: '',
    });
    expect(posts[0].page_url).toMatch(/\/docs\/getting-started\/quickstart$/);
    expect(posts[0].started).toBeTruthy();
    // Sent straight away, the form holds the request past the server's
    // three-second bot check rather than letting it be dropped.
    expect(posts[0].sentAt - loadedAt).toBeGreaterThanOrEqual(3000);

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
    await dialog.getByRole('button', { name: 'Send message' }).click();
    await expect(dialog.getByRole('heading', { name: 'Message sent' })).toBeVisible();

    expect(posts[0]).toMatchObject({ mode: 'widget' });
    expect(posts[0].host_url).toMatch(/127\.0\.0\.1:8000\/$/);

    await dialog.getByRole('button', { name: 'Back to help' }).last().click();
    await expect(dialog).toBeHidden();
    await expect(frame.getByRole('searchbox', { name: 'Search documentation' })).toBeVisible();
});

test('a captcha loads only when the form opens, is required, and sends its token', async ({ page, context }) => {
    await context.addCookies([{ name: 'docent_demo_captcha', value: 'demo', url: 'http://127.0.0.1:8000' }]);
    await page.goto('/docs/getting-started/quickstart');
    const posts = capturePosts(page);

    await expect(page.locator('script[src*="/demo/captcha.js"]')).toHaveCount(0);
    const dialog = await openContact(page);
    const captcha = dialog.locator('[data-demo-captcha]');
    await expect(captcha).toHaveText('I am human');

    await fillForm(dialog);
    await dialog.getByRole('button', { name: 'Send message' }).click();
    await expect(dialog.getByText('Please complete the verification and try again.')).toBeVisible();

    await captcha.click();
    await expect(captcha).toHaveText('Verified');
    await expect(dialog.getByText('Please complete the verification and try again.')).toBeHidden();
    await dialog.getByRole('button', { name: 'Send message' }).click();

    await expect(dialog.getByRole('heading', { name: 'Message sent' })).toBeVisible();
    expect(posts.map((post) => post.captcha_token)).toEqual(['', 'demo-human']);
});

test('a search with no results offers the form, with the query as the subject', async ({ page }) => {
    const search = await openSearch(page);
    await search.getByRole('textbox', { name: 'Search documentation' }).fill('zzqx flux capacitor');
    await search.locator('[data-docent-contact-handoff]').click();

    const dialog = page.locator(panel);
    await expect(dialog).toBeVisible();
    await expect(page.locator(searchDialog)).toBeHidden();
    await expect(dialog.getByLabel('Subject', { exact: true })).toHaveValue('zzqx flux capacitor');
});

test('an unhelpful Assistant answer offers the form, with the question as the subject', async ({ page }) => {
    const assistant = await openAssistant(page);
    await askQuestion(assistant, 'How do I add a video?');

    await expect(assistant.locator('[data-docent-contact-handoff]')).toBeHidden();
    await assistant.getByRole('button', { name: 'Not helpful' }).last().click();
    await assistant.locator('[data-docent-contact-handoff]').last().click();

    const dialog = page.locator(panel);
    await expect(dialog).toBeVisible();
    await expect(dialog.getByLabel('Subject', { exact: true })).toHaveValue('How do I add a video?');
});

test('a widget search with no results offers the form', async ({ page }) => {
    await page.goto('/');
    const frame = await openWidget(page);
    await frame.getByRole('searchbox', { name: 'Search documentation' }).fill('zzqx flux capacitor');
    await frame.locator('[data-docent-contact-handoff]').click();

    const dialog = frame.locator('[data-docent-contact][role="dialog"]');
    await expect(dialog).toBeVisible();
    await expect(dialog.getByLabel('Subject', { exact: true })).toHaveValue('zzqx flux capacitor');
});

test('a server crash shows the form’s own wording, never the server’s', async ({ page }) => {
    await page.route('**/docs/_contact', (route) => route.fulfill({
        status: 500,
        contentType: 'application/json',
        body: JSON.stringify({ message: 'SQLSTATE[22001]: String data, right truncated' }),
    }));
    const dialog = await openContact(page);
    await fillForm(dialog);
    await dialog.getByRole('button', { name: 'Send message' }).click();

    await expect(dialog.getByText('We couldn’t send your message. Please try again in a moment.')).toBeVisible();
    await expect(dialog.getByText('SQLSTATE')).toHaveCount(0);
    await expect(dialog.getByLabel('Message', { exact: true })).toHaveValue('Last month’s invoice never arrived.');
});
