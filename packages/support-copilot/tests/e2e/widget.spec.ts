import { expect, test } from '@playwright/test';
import { ORIGIN, answer, config, json, openShop, sse } from './shop';

const askUrl = `${ORIGIN}/support-copilot/ask/stream`;

test('answers a question with a cited source', async ({ page }) => {
    let sent: Record<string, unknown> | null = null;
    await page.route(askUrl, (route) => {
        sent = route.request().postDataJSON();
        return route.fulfill({
            contentType: 'text/event-stream',
            body: sse([['status', { stage: 'searching' }], ['delta', { text: 'Delivery takes ' }], ['delta', { text: '1–3 working days [1].' }], ['done', answer]]),
        });
    });
    await openShop(page);

    await page.getByRole('button', { name: 'Open chat' }).click();
    await expect(page.getByRole('dialog')).toBeVisible();
    await expect(page.getByText('Hello! How can I help?')).toBeVisible();

    await page.getByRole('textbox', { name: 'Your question' }).fill('How long does delivery take?');
    await page.keyboard.press('Enter');

    await expect(page.getByText('Delivery takes 1–3 working days')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Source 1: Delivery times' })).toHaveAttribute('href', `${ORIGIN}/help/shipping`);
    await expect(page.getByRole('list', { name: 'Sources' })).toContainText('Delivery times');
    expect(sent).toMatchObject({ question: 'How long does delivery take?', locale: 'en' });
});

test('keeps the conversation after a reload and sends it with the next question', async ({ page }) => {
    const bodies: Record<string, unknown>[] = [];
    await page.route(askUrl, (route) => {
        bodies.push(route.request().postDataJSON());
        return route.fulfill({ contentType: 'text/event-stream', body: sse([['done', answer]]) });
    });
    await openShop(page);
    await page.getByRole('button', { name: 'Open chat' }).click();
    await page.getByRole('textbox', { name: 'Your question' }).fill('Delivery time?');
    await page.getByRole('button', { name: 'Send' }).click();
    await expect(page.getByText('Delivery takes 1–3 working days')).toBeVisible();

    await page.reload();
    await expect(page.getByText('Delivery takes 1–3 working days')).toBeVisible();
    await page.getByRole('textbox', { name: 'Your question' }).fill('And to Austria?');
    await page.keyboard.press('Enter');

    await expect.poll(() => bodies.length).toBe(2);
    expect(bodies[1]).toMatchObject({ question: 'And to Austria?', conversation: answer.conversation });
});

test('rates an answer and sends a comment with a thumbs down', async ({ page }) => {
    const ratings: Record<string, unknown>[] = [];
    await page.route(askUrl, (route) => route.fulfill({ contentType: 'text/event-stream', body: sse([['done', answer]]) }));
    await page.route(`${ORIGIN}/support-copilot/feedback`, (route) => {
        ratings.push(route.request().postDataJSON());
        return json(route, { ok: true });
    });
    await openShop(page);
    await page.getByRole('button', { name: 'Open chat' }).click();
    await page.getByRole('textbox', { name: 'Your question' }).fill('Delivery time?');
    await page.keyboard.press('Enter');

    await page.getByRole('button', { name: 'Not helpful' }).click();
    await expect(page.getByText('Thank you for your feedback!')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Not helpful' })).toHaveAttribute('aria-pressed', 'true');

    await page.getByRole('textbox', { name: 'What was missing?' }).fill('Austria is missing');
    await page.locator('form.comment').getByRole('button', { name: 'Send' }).click();

    await expect.poll(() => ratings.length).toBe(2);
    expect(ratings[0]).toMatchObject({ request: 7, rating: 'down', comment: null, conversation: answer.conversation });
    expect(ratings[1]).toMatchObject({ rating: 'down', comment: 'Austria is missing' });
});

test('shows the daily limit note', async ({ page }) => {
    await page.route(askUrl, (route) => json(route, { message: 'Daily question limit reached.', code: 'daily_limit' }, 429));
    await openShop(page);
    await page.getByRole('button', { name: 'Open chat' }).click();
    await page.getByRole('textbox', { name: 'Your question' }).fill('Delivery time?');
    await page.keyboard.press('Enter');

    await expect(page.getByRole('alert')).toHaveText('Come back tomorrow.');
});

test('hands the conversation over to a person', async ({ page }) => {
    let handoff: Record<string, unknown> | null = null;
    await page.route(`${ORIGIN}/support-copilot/handoff`, (route) => {
        handoff = route.request().postDataJSON();
        return json(route, { conversation: answer.conversation, handoff: 'open' });
    });
    await page.route(`${ORIGIN}/support-copilot/conversation`, (route) =>
        json(route, { handoff: 'in_progress', replies: [{ id: 1, text: 'Your parcel left today.', author: 'Mia' }] }),
    );
    await openShop(page);
    await page.getByRole('button', { name: 'Open chat' }).click();
    await page.getByRole('button', { name: 'Talk to a person' }).click();

    await page.getByRole('textbox', { name: 'E-mail' }).fill('kim@example.test');
    await page.getByRole('textbox', { name: 'Note' }).fill('Where is my parcel?');
    await page.getByRole('button', { name: 'Send request' }).click();

    await expect(page.getByText('We will get back to you.')).toBeVisible();
    await expect(page.getByText('Your parcel left today.')).toBeVisible();
    expect(handoff).toMatchObject({ email: 'kim@example.test', note: 'Where is my parcel?', reason: 'button', locale: 'en' });
});

test('mounts from one script tag and loads its config', async ({ page }) => {
    let requested = '';
    await page.route(`${ORIGIN}/support-copilot/widget/config**`, (route) => {
        requested = route.request().url();
        return json(route, { ...config, privacyUrl: null });
    });
    await openShop(page, '<script src="/support-copilot/widget.js?v=1" data-locale="en" data-privacy-url="/datenschutz" defer></script>');

    await page.getByRole('button', { name: 'Open chat' }).click();
    await expect(page.getByText('Hello! How can I help?')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Privacy' })).toHaveAttribute('href', `${ORIGIN}/datenschutz`);
    expect(requested).toBe(`${ORIGIN}/support-copilot/widget/config?locale=en`);
});

test('does not render links to other schemes', async ({ page }) => {
    const evil = { ...answer, citations: [{ number: 1, title: 'Evil', url: 'javascript:alert(1)', source: 'help' }] };
    await page.route(askUrl, (route) => route.fulfill({ contentType: 'text/event-stream', body: sse([['done', evil]]) }));
    await openShop(page);
    await page.getByRole('button', { name: 'Open chat' }).click();
    await page.getByRole('textbox', { name: 'Your question' }).fill('Delivery time?');
    await page.keyboard.press('Enter');

    await expect(page.getByRole('list', { name: 'Sources' })).toContainText('Evil');
    await expect(page.locator('a[href^="javascript:"]')).toHaveCount(0);
});
