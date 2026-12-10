import { readFileSync } from 'node:fs';
import type { Page, Route } from '@playwright/test';

/**
 * A fake shop for the built widget: serves a page and widget.js, and
 * answers the widget's requests so the tests need no PHP server.
 */
export const ORIGIN = 'http://shop.test';

const widget = readFileSync(new URL('../../resources/dist/widget.js', import.meta.url), 'utf8');

export const config = {
    endpoint: `${ORIGIN}/support-copilot/ask/stream`,
    handoffEndpoint: `${ORIGIN}/support-copilot/handoff`,
    conversationEndpoint: `${ORIGIN}/support-copilot/conversation`,
    feedbackEndpoint: `${ORIGIN}/support-copilot/feedback`,
    feedbackMaxChars: 500,
    locale: 'en',
    signedIn: false,
    maxChars: 500,
    privacyUrl: '/privacy',
    loginUrl: null,
    strings: {
        title: 'Shop assistant',
        open: 'Open chat',
        close: 'Close',
        clear: 'Clear',
        placeholder: 'Your question',
        send: 'Send',
        greeting: 'Hello! How can I help?',
        privacy: 'Privacy',
        stage: { sending: 'Sending…', searching: 'Searching…' },
        feedback: { question: 'Helpful?', up: 'Helpful', down: 'Not helpful', thanks: 'Thank you for your feedback!', comment: 'What was missing?', send: 'Send' },
        handoff: { open: 'Talk to a person', title: 'Contact', email: 'E-mail', note: 'Note', note_required: 'Note', submit: 'Send request', cancel: 'Cancel', done: 'We will get back to you.', error: 'Please check your input.' },
        error: { network: 'The connection failed.', rate_limit: 'Too many requests.', daily_limit: 'Come back tomorrow.', validation: 'Between 3 and :max characters.', verify: 'Order number and e-mail, please.' },
        verify: { title: 'Verify your order', order: 'Order number', email: 'E-mail', submit: 'Check' },
    },
};

export function sse(events: [string, unknown][]): string {
    return events.map(([event, data]) => `event: ${event}\ndata: ${JSON.stringify(data)}\n\n`).join('');
}

export const answer = {
    status: 'answered',
    locale: 'en',
    text: 'Delivery takes 1–3 working days [1].',
    citations: [{ number: 1, title: 'Delivery times', url: '/help/shipping', source: 'help' }],
    products: [],
    orders: [],
    handoff_suggested: false,
    request: 7,
    conversation: 'c'.repeat(40),
};

/** Serves the page (Blade-style mount point by default) and widget.js. */
export async function openShop(page: Page, body?: string): Promise<void> {
    const html = body ?? `<div id="support-copilot-widget" data-config='${JSON.stringify(config).replace(/'/g, '&#39;')}'></div><script src="/support-copilot/widget.js" defer></script>`;
    await page.route(`${ORIGIN}/`, (route) => route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="en"><body><h1>Shop</h1>${html}</body></html>` }));
    await page.route(`${ORIGIN}/support-copilot/widget.js**`, (route) => route.fulfill({ contentType: 'application/javascript', body: widget }));
    await page.goto(`${ORIGIN}/`);
}

export function json(route: Route, data: unknown, status = 200): Promise<void> {
    return route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(data) });
}
