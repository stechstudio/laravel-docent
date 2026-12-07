import { expect, test } from '@playwright/test';
import { expectNoSeriousAxeViolations, loginAs, logout } from './helpers.js';

test('a sent message lands in the admin inbox, where support can read and close it', async ({ page }) => {
    const subject = `Inbox check ${Date.now()}`;

    await page.goto('/docs/getting-started/quickstart');
    await page.evaluate(() => sessionStorage.clear());
    await page.getByRole('button', { name: 'Contact support' }).click();
    const dialog = page.locator('[data-docent-contact] [role="dialog"]');
    await dialog.getByLabel('Name', { exact: true }).fill('Grace Hopper');
    await dialog.getByLabel('Email', { exact: true }).fill('grace@example.test');
    await dialog.getByLabel('Subject', { exact: true }).fill(subject);
    await dialog.getByLabel('Topic', { exact: true }).selectOption('bug');
    await dialog.getByLabel('Message', { exact: true }).fill('The export button\n<b>does nothing</b>.');
    await dialog.getByRole('button', { name: 'Send message' }).click();
    await expect(dialog.getByRole('heading', { name: 'Message sent' })).toBeVisible();

    await loginAs(page, 'admin');
    await page.goto('/docs/admin');
    await page.locator('[data-docent-admin-messages]').click();
    await expect(page.getByRole('heading', { name: 'Messages', level: 1 })).toBeVisible();
    await expectNoSeriousAxeViolations(page);

    await page.getByRole('link', { name: new RegExp(subject) }).click();
    await expect(page.getByRole('heading', { name: subject })).toBeVisible();
    await expect(page.getByText('<b>does nothing</b>.')).toBeVisible();
    await expect(page.getByText('Something isn’t working')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Reply by email' })).toHaveAttribute('href', /^mailto:grace@example\.test\?subject=Re%3A%20Inbox%20check/);
    await expectNoSeriousAxeViolations(page);

    await page.getByRole('button', { name: 'Mark handled' }).click();
    await expect(page.getByRole('status')).toHaveText('Marked as handled.');
    await expect(page.getByRole('link', { name: new RegExp(subject) })).toHaveCount(0);

    await page.goto('/docs/admin/messages?status=handled');
    await expect(page.getByRole('link', { name: new RegExp(subject) })).toBeVisible();

    await logout(page);
});
