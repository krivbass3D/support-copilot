/*!
 * Support Copilot chat widget (MIT). Source: resources/js, build: npm run build.
 */
/*
 * Two ways to embed it:
 *  - Blade: <x-support-copilot::widget /> renders #support-copilot-widget
 *    with the config in data-config, plus this script.
 *  - One line: a script tag pointing at {prefix}/widget.js (data-locale,
 *    data-privacy-url, data-login-url optional). The widget then creates
 *    its own mount point and loads its config from {prefix}/widget/config.
 *
 * Renders inside a Shadow DOM so the shop's CSS cannot leak in, and reads
 * answers from POST {endpoint} as Server-Sent Events: status → delta… →
 * done (or error).
 *
 * All server text is inserted with textContent; links only for http(s)
 * URLs or paths on this site. The bubbles are kept in sessionStorage
 * (this tab only); order number and e-mail of a guest check stay in memory.
 * The server keeps the conversation for follow-up questions; the widget
 * only holds its random token. "Talk to a person" sends a handoff request
 * (POST {handoffEndpoint}); while it is open, operator replies are fetched
 * from POST {conversationEndpoint}. Thumbs up / down under an answer goes
 * to POST {feedbackEndpoint}; a thumbs down offers an optional comment.
 */
import { events } from './sse';
import { CSS, ICON_CHAT, ICON_CLOSE, ICON_DOWN, ICON_PERSON, ICON_TRASH, ICON_UP } from './styles';
import type { AnswerPayload, Guest, Order, Product, Rating, StoredAnswer, WidgetConfig, WidgetState } from './types';

const ROOT_ID = 'support-copilot-widget';

// Answers worth rating: not the greeting, not verification prompts or errors.
const RATEABLE = ['answered', 'not_found'];

class WidgetError extends Error {}

interface Field {
    label: HTMLLabelElement;
    input: HTMLInputElement;
}

// Only valid while this script runs for the first time (not in callbacks).
const script = document.currentScript instanceof HTMLScriptElement ? document.currentScript : null;

function boot(): void {
    const existing = document.getElementById(ROOT_ID);

    if (existing?.dataset.config !== undefined) {
        try {
            mount(existing, JSON.parse(existing.dataset.config || '{}') as WidgetConfig);
        } catch {
            // broken config: no widget
        }
        return;
    }

    // One-line embed: fetch the config next to the script ({prefix}/widget/config).
    if (!script?.src) return;
    const url = new URL('widget/config', script.src);
    const locale = script.dataset.locale || document.documentElement.lang.split('-')[0];
    if (locale) url.searchParams.set('locale', locale);

    fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then((response) => (response.ok ? (response.json() as Promise<WidgetConfig>) : null))
        .then((config) => {
            if (!config) return;
            if (script.dataset.privacyUrl) config.privacyUrl = script.dataset.privacyUrl;
            if (script.dataset.loginUrl && !config.signedIn) config.loginUrl = script.dataset.loginUrl;
            let root = document.getElementById(ROOT_ID);
            if (!root) {
                root = document.createElement('div');
                root.id = ROOT_ID;
                document.body.append(root);
            }
            mount(root, config);
        })
        .catch(() => {
            // offline or no widget route: no widget
        });
}

function mount(root: HTMLElement, config: WidgetConfig): void {
    if (root.dataset.mounted) return;
    root.dataset.mounted = '1';

    const t = config.strings || {};
    const maxChars = config.maxChars || 500;
    const storageKey = 'support-copilot:' + config.locale;
    const state = load();
    let guest: Guest | null = null; // after a guest check, memory only
    let busy = false;
    let pollTimer: ReturnType<typeof setInterval> | null = null;

    const shadow = root.attachShadow({ mode: 'open' });
    shadow.innerHTML = `<style>${CSS}</style>
        <div class="wrap">
            <div class="panel" role="dialog" aria-labelledby="sc-title" hidden>
                <header>
                    <div class="titles"><h2 id="sc-title"></h2><p class="subtitle"></p></div>
                    <button type="button" class="icon-btn person">${ICON_PERSON}</button>
                    <button type="button" class="icon-btn clear">${ICON_TRASH}</button>
                    <button type="button" class="icon-btn close">${ICON_CLOSE}</button>
                </header>
                <p class="notice"></p>
                <div class="log" aria-live="polite"></div>
                <form class="ask" novalidate>
                    <label class="sr" for="sc-input"></label>
                    <textarea id="sc-input" rows="1"></textarea>
                    <button type="submit" class="send"></button>
                </form>
            </div>
            <button type="button" class="launcher" aria-expanded="false">${ICON_CHAT}</button>
        </div>`;

    const $ = <T extends HTMLElement = HTMLElement>(selector: string): T => shadow.querySelector<T>(selector)!;
    const panel = $('.panel');
    const launcher = $<HTMLButtonElement>('.launcher');
    const log = $('.log');
    const form = $<HTMLFormElement>('form.ask');
    const input = $<HTMLTextAreaElement>('textarea');
    const send = $<HTMLButtonElement>('.send');
    const close = $<HTMLButtonElement>('.close');
    const clear = $<HTMLButtonElement>('.clear');
    const person = $<HTMLButtonElement>('.person');

    $('#sc-title').textContent = t.title || 'Support';
    $('.subtitle').textContent = t.subtitle || '';
    launcher.setAttribute('aria-label', t.open || 'Open chat');
    close.setAttribute('aria-label', t.close || 'Close');
    close.title = t.close || 'Close';
    clear.setAttribute('aria-label', t.clear || 'Clear');
    clear.title = t.clear || 'Clear';
    if (config.handoffEndpoint) {
        person.setAttribute('aria-label', t.handoff?.open || 'Talk to a person');
        person.title = t.handoff?.open || 'Talk to a person';
    } else {
        person.remove();
    }
    $('label.sr').textContent = t.placeholder || '';
    input.placeholder = t.placeholder || '';
    input.maxLength = maxChars;
    send.textContent = t.send || 'Send';

    const notice = $('.notice');
    notice.textContent = (t.notice || '') + ' ';
    const privacy = link(config.privacyUrl, t.privacy);
    if (privacy) notice.append(privacy);

    render();
    if (state.open) toggle(true, false);

    launcher.addEventListener('click', () => toggle(!!panel.hidden));
    close.addEventListener('click', () => toggle(false));
    clear.addEventListener('click', () => {
        if (busy) return;
        state.messages = [];
        state.pending = null;
        // A new conversation: the server starts a fresh history.
        state.conversation = null;
        state.handoff = null;
        state.seen = [];
        guest = null;
        save();
        render();
        stopPolling();
        input.focus();
    });
    person.addEventListener('click', () => showHandoffForm('button'));
    shadow.addEventListener('keydown', (event) => {
        if ((event as KeyboardEvent).key === 'Escape' && !panel.hidden) toggle(false);
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            form.requestSubmit();
        }
    });
    input.addEventListener('input', autosize);
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const question = input.value.trim();
        if (busy || question === '') return;
        if (question.length < 3 || question.length > maxChars) {
            addError(format(t.error?.validation));
            return;
        }
        input.value = '';
        autosize();
        void ask(question);
    });

    function toggle(open: boolean, focus = true): void {
        panel.hidden = !open;
        launcher.setAttribute('aria-expanded', String(open));
        state.open = open;
        save();
        if (open) {
            log.scrollTop = log.scrollHeight;
            if (focus) input.focus();
            startPolling();
        } else {
            stopPolling();
            if (focus) launcher.focus();
        }
    }

    // While a handoff is open and the panel is visible: fetch operator replies now and every 30 s.
    function startPolling(): void {
        stopPolling();
        if (!state.conversation || !isHandoffOpen()) return;
        void fetchReplies();
        pollTimer = setInterval(fetchReplies, 30000);
    }

    function stopPolling(): void {
        if (pollTimer) clearInterval(pollTimer);
        pollTimer = null;
    }

    function isHandoffOpen(): boolean {
        return state.handoff === 'open' || state.handoff === 'in_progress';
    }

    // A verified guest's conversation opens only with the same order again (server rule).
    function guestCheck(): { guest?: Guest } {
        return guest && !config.signedIn ? { guest: { order: guest.order, email: guest.email } } : {};
    }

    function post(url: string, body: unknown, accept = 'application/json'): Promise<Response> {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: accept },
            credentials: 'same-origin',
            body: JSON.stringify(body),
        });
    }

    async function fetchReplies(): Promise<void> {
        if (!state.conversation || !config.conversationEndpoint) return;
        try {
            const response = await post(config.conversationEndpoint, { conversation: state.conversation, ...guestCheck() });
            if (!response.ok) return;
            const data = (await response.json()) as { handoff?: string | null; replies?: { id: number; text?: string; author?: string }[] };
            state.handoff = data.handoff || null;
            for (const reply of data.replies || []) {
                if (state.seen.includes(reply.id)) continue;
                state.seen.push(reply.id);
                const message = { role: 'operator', text: String(reply.text || ''), author: reply.author || '' } as const;
                state.messages.push(message);
                log.append(operatorBubble(message));
                scroll();
            }
            save();
            if (!isHandoffOpen()) stopPolling();
        } catch {
            // offline: try again on the next tick
        }
    }

    function showHandoffForm(reason: 'button' | 'suggested'): void {
        const endpoint = config.handoffEndpoint;
        if (!endpoint || busy) return;
        shadow.querySelector('form.handoff')?.remove();
        const hasQuestions = state.messages.some((message) => message.role === 'user');

        const el = document.createElement('form');
        el.className = 'verify handoff';
        el.noValidate = true;
        const intro = document.createElement('p');
        intro.textContent = t.handoff?.intro || '';
        el.append(strong(t.handoff?.title), intro);

        let email: Field | null = null;
        if (!config.signedIn) {
            email = field(t.handoff?.email, 'email', '', 'email');
            el.append(email.label);
        }

        const noteLabel = document.createElement('label');
        noteLabel.append(document.createTextNode((hasQuestions ? t.handoff?.note : t.handoff?.note_required) || ''));
        const note = document.createElement('textarea');
        note.rows = 3;
        note.maxLength = 1000;
        noteLabel.append(note);
        el.append(noteLabel);

        const row = document.createElement('div');
        row.className = 'row';
        const submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = 'send';
        submit.textContent = t.handoff?.submit || 'Send';
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'link-btn';
        cancel.textContent = t.handoff?.cancel || 'Cancel';
        cancel.addEventListener('click', () => {
            el.remove();
            input.focus();
        });
        row.append(submit, cancel);
        el.append(row);

        el.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (busy) return;
            const address = email ? email.input.value.trim() : null;
            const body = { conversation: state.conversation, locale: config.locale, note: note.value.trim(), reason, ...guestCheck(), ...(address !== null ? { email: address } : {}) };
            if ((address !== null && !/^\S+@\S+\.\S+$/.test(address)) || (!hasQuestions && body.note === '')) {
                addError(t.handoff?.error);
                return;
            }
            busy = true;
            submit.disabled = true;
            try {
                const response = await post(endpoint, body);
                if (response.status === 422) throw new WidgetError(t.handoff?.error);
                if (response.status === 429) throw new WidgetError(t.error?.rate_limit);
                if (!response.ok) throw new WidgetError(t.error?.network);
                const data = (await response.json()) as { conversation?: string; handoff?: string };
                state.conversation = data.conversation || state.conversation;
                state.handoff = data.handoff || 'open';
                const answer: StoredAnswer = { status: 'answered', text: t.handoff?.done || '' };
                state.messages.push({ role: 'bot', answer });
                save();
                el.replaceWith(botBubble(answer));
                startPolling();
            } catch (error) {
                addError(error instanceof WidgetError && error.message ? error.message : t.error?.network);
            } finally {
                busy = false;
                submit.disabled = false;
                scroll();
            }
        });

        log.append(el);
        scroll();
        queueMicrotask(() => (email ? email.input : note).focus());
    }

    async function ask(question: string, verification: Guest | null = null): Promise<void> {
        busy = true;
        send.disabled = true;
        if (!verification) {
            state.messages.push({ role: 'user', text: question });
            save();
            log.append(userBubble(question));
        }
        state.pending = null;

        const status = statusLine(t.stage?.sending);
        log.append(status);
        scroll();

        const bubble = document.createElement('div');
        bubble.className = 'msg bot';
        let text = '';
        let answer: AnswerPayload | null = null;

        const credentials = verification || guest;
        const body = {
            question,
            locale: config.locale,
            ...(state.conversation ? { conversation: state.conversation } : {}),
            ...(credentials && !config.signedIn ? credentials : {}),
        };

        try {
            const response = await post(config.endpoint, body, 'text/event-stream');

            if (response.status === 429) {
                const { code } = (await response.json().catch(() => ({}))) as { code?: string };
                throw new WidgetError(code === 'daily_limit' ? t.error?.daily_limit : t.error?.rate_limit);
            }
            if (response.status === 422) {
                const { errors } = (await response.json().catch(() => ({}))) as { errors?: Record<string, unknown> };
                const fields = Object.keys(errors || {});
                throw new WidgetError(fields.some((f) => f === 'order' || f === 'email') ? t.error?.verify : format(t.error?.validation));
            }
            if (!response.ok || !response.body) throw new WidgetError(t.error?.network);

            for await (const { event, data } of events(response.body)) {
                if (event === 'status') {
                    status.lastElementChild!.textContent = t.stage?.[data.stage] || '';
                } else if (event === 'delta') {
                    if (!bubble.isConnected) {
                        status.remove();
                        log.append(bubble);
                    }
                    text += data.text || '';
                    bubble.textContent = text;
                    scroll();
                } else if (event === 'done') {
                    answer = data as AnswerPayload;
                } else if (event === 'error') {
                    throw new WidgetError(t.error?.network);
                }
            }

            if (!answer) throw new WidgetError(t.error?.network);

            if (verification && answer.status !== 'order_not_found') guest = verification;
            if (typeof answer.conversation === 'string') state.conversation = answer.conversation;

            // The stored copy is what the bubble shows and what a rating updates.
            const stored = slim(answer);
            state.messages.push({ role: 'bot', answer: stored });
            save();
            status.remove();
            // No text pieces streamed (e.g. a cached or fallback answer): the bubble is not in the log yet.
            if (bubble.isConnected) bubble.replaceWith(botBubble(stored));
            else log.append(botBubble(stored));

            if (needsVerification(answer)) {
                state.pending = question;
                save();
                log.append(verifyForm(question));
            }
        } catch (error) {
            status.remove();
            bubble.remove();
            addError(error instanceof WidgetError && error.message ? error.message : t.error?.network);
        } finally {
            busy = false;
            send.disabled = false;
            scroll();
            if (!panel.hidden && !shadow.querySelector('form.verify')) input.focus();
        }
    }

    function render(): void {
        log.replaceChildren();
        log.append(botBubble({ status: 'answered', text: t.greeting || '' }));
        for (const message of state.messages) {
            if (message.role === 'user') log.append(userBubble(message.text));
            else if (message.role === 'operator') log.append(operatorBubble(message));
            else log.append(botBubble(message.answer));
        }
        if (state.pending && !config.signedIn) log.append(verifyForm(state.pending));
    }

    function userBubble(text: string): HTMLElement {
        const el = document.createElement('div');
        el.className = 'msg user';
        el.textContent = text;
        return el;
    }

    function operatorBubble(message: { text: string; author: string }): HTMLElement {
        const el = document.createElement('div');
        el.className = 'msg operator';
        const who = document.createElement('span');
        who.className = 'who';
        who.textContent = [t.handoff?.operator || 'Team', message.author].filter(Boolean).join(' · ');
        el.append(who, document.createTextNode(message.text || ''));
        return el;
    }

    function botBubble(answer: StoredAnswer): HTMLElement {
        const el = document.createElement('div');
        el.className = 'msg bot' + (answer.status === 'blocked' ? ' blocked' : '');
        const citations = new Map((answer.citations || []).map((c) => [String(c.number), c]));

        // Text with [n] markers → superscript links to the cited source.
        const parts = String(answer.text || '').split(/(\[\d+\])/);
        for (const part of parts) {
            const match = /^\[(\d+)\]$/.exec(part);
            const citation = match ? citations.get(match[1]) : undefined;
            const a = match && citation ? link(citation.url, match[1]) : null;
            if (match && citation && a) {
                const sup = document.createElement('sup');
                a.title = citation.title;
                a.setAttribute('aria-label', `${t.source || 'Source'} ${match[1]}: ${citation.title}`);
                sup.append(a);
                el.append(sup);
            } else if (part !== '' && !match) {
                el.append(document.createTextNode(part));
            }
        }

        const extra = document.createElement('div');
        extra.className = 'extra';

        if (citations.size > 0) {
            const list = document.createElement('ol');
            list.className = 'sources';
            list.setAttribute('aria-label', t.sources || 'Sources');
            for (const citation of citations.values()) {
                const item = document.createElement('li');
                item.value = citation.number;
                item.append(link(citation.url, citation.title) || document.createTextNode(citation.title));
                list.append(item);
            }
            extra.append(list);
        }

        for (const product of answer.products || []) extra.append(productCard(product));
        for (const order of answer.orders || []) extra.append(orderCard(order));

        if (answer.handoff_suggested && config.handoffEndpoint && !isHandoffOpen()) {
            const offer = document.createElement('button');
            offer.type = 'button';
            offer.className = 'link-btn';
            offer.textContent = t.handoff?.suggest || 'Talk to a person?';
            offer.addEventListener('click', () => showHandoffForm('suggested'));
            extra.append(offer);
        }

        if (config.feedbackEndpoint && Number.isInteger(answer.request) && RATEABLE.includes(answer.status)) {
            extra.append(rating(answer, config.feedbackEndpoint));
        }

        if (extra.childElementCount > 0) el.append(extra);
        return el;
    }

    // Thumbs up / down; a thumbs down then offers an optional comment.
    function rating(answer: StoredAnswer, endpoint: string): HTMLElement {
        const box = document.createElement('div');
        box.className = 'rating';
        const row = document.createElement('div');
        row.className = 'rate';
        const label = document.createElement('span');
        label.textContent = answer.rating ? t.feedback?.thanks || 'Thank you!' : t.feedback?.question || 'Helpful?';
        const choices: [Rating, string, string][] = [
            ['up', ICON_UP, t.feedback?.up || 'Helpful'],
            ['down', ICON_DOWN, t.feedback?.down || 'Not helpful'],
        ];
        const buttons = choices.map(([value, icon, text]) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.innerHTML = icon;
            button.title = text;
            button.dataset.rating = value;
            button.setAttribute('aria-label', text);
            button.setAttribute('aria-pressed', String(answer.rating === value));
            button.addEventListener('click', () => void rate(value));
            return button;
        });
        row.append(label, ...buttons);
        box.append(row);

        async function rate(value: Rating, comment: string | null = null): Promise<void> {
            const ok = await sendFeedback(endpoint, answer, value, comment);
            if (!ok) {
                label.textContent = t.error?.network || 'The connection failed.';
                return;
            }
            answer.rating = value;
            save();
            label.textContent = t.feedback?.thanks || 'Thank you!';
            for (const button of buttons) button.setAttribute('aria-pressed', String(button.dataset.rating === value));
            box.querySelector('form.comment')?.remove();
            if (value === 'down' && comment === null) box.append(commentForm((text) => void rate('down', text)));
            scroll();
        }

        return box;
    }

    function commentForm(onSubmit: (text: string) => void): HTMLFormElement {
        const el = document.createElement('form');
        el.className = 'comment';
        const area = document.createElement('textarea');
        area.rows = 1;
        area.maxLength = config.feedbackMaxChars || 500;
        area.placeholder = t.feedback?.comment || 'What was wrong? (optional)';
        area.setAttribute('aria-label', area.placeholder);
        const submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = 'send';
        submit.textContent = t.feedback?.send || 'Send';
        el.append(area, submit);
        el.addEventListener('submit', (event) => {
            event.preventDefault();
            if (area.value.trim() === '') {
                el.remove();
                return;
            }
            submit.disabled = true;
            onSubmit(area.value.trim());
        });
        return el;
    }

    async function sendFeedback(endpoint: string, answer: StoredAnswer, value: Rating, comment: string | null): Promise<boolean> {
        if (!state.conversation) return false;
        try {
            const response = await post(endpoint, { conversation: state.conversation, request: answer.request, rating: value, comment, ...guestCheck() });
            return response.ok;
        } catch {
            return false;
        }
    }

    function productCard(product: Product): HTMLElement {
        const card = document.createElement('div');
        card.className = 'card';
        card.append(strong(product.name));
        const line = document.createElement('div');
        if (product.price) line.append(document.createTextNode(product.price + ' · '));
        const availability = document.createElement('span');
        availability.className = 'avail-' + String(product.availability_status || '').replace(/[^a-z_]/g, '');
        availability.textContent = product.availability || '';
        line.append(availability);
        card.append(line);
        const a = link(product.url, t.product?.details);
        if (a) card.append(a);
        return card;
    }

    function orderCard(order: Order): HTMLElement {
        const card = document.createElement('div');
        card.className = 'card';
        card.append(strong(`${order.reference} · ${order.status_label || order.status || ''}`));
        const meta = document.createElement('div');
        meta.className = 'muted';
        meta.textContent = [
            order.placed_at ? `${t.order?.placed || ''} ${order.placed_at}` : '',
            order.total ? `${t.order?.total || ''} ${order.total}` : '',
        ]
            .filter(Boolean)
            .join(' · ');
        card.append(meta);
        for (const shipment of order.shipments || []) {
            const line = document.createElement('div');
            line.textContent = [t.order?.tracking || '', shipment.carrier, shipment.tracking_number, shipment.status_label ? `(${shipment.status_label})` : '']
                .filter(Boolean)
                .join(' ');
            card.append(line);
        }
        const a = link(order.url, t.order?.details);
        if (a) card.append(a);
        return card;
    }

    function verifyForm(question: string): HTMLFormElement {
        const el = document.createElement('form');
        el.className = 'verify';
        el.noValidate = true;
        const title = strong(t.verify?.title);
        const order = field(t.verify?.order, 'text', 'WH-XXXXXX', 'off');
        const email = field(t.verify?.email, 'email', '', 'email');
        const row = document.createElement('div');
        row.className = 'row';
        const submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = 'send';
        submit.textContent = t.verify?.submit || 'OK';
        row.append(submit);
        const login = link(config.loginUrl, t.verify?.or_login);
        if (login) row.append(login);
        el.append(title, order.label, email.label, row);

        el.addEventListener('submit', (event) => {
            event.preventDefault();
            if (busy) return;
            const credentials = { order: order.input.value.trim().toUpperCase(), email: email.input.value.trim() };
            if (credentials.order === '' || credentials.email === '') {
                addError(t.error?.verify);
                return;
            }
            el.remove();
            void ask(question, credentials);
        });
        queueMicrotask(() => order.input.focus());
        return el;
    }

    function field(labelText: string | undefined, type: string, placeholder: string, autocomplete: AutoFill): Field {
        const label = document.createElement('label');
        label.append(document.createTextNode(labelText || ''));
        const el = document.createElement('input');
        el.type = type;
        el.placeholder = placeholder;
        el.autocomplete = autocomplete;
        el.maxLength = type === 'email' ? 255 : 20;
        label.append(el);
        return { label, input: el };
    }

    function statusLine(text?: string): HTMLElement {
        const el = document.createElement('div');
        el.className = 'status';
        el.setAttribute('role', 'status');
        el.innerHTML = '<span class="dots" aria-hidden="true"><i></i><i></i><i></i></span><span></span>';
        el.lastElementChild!.textContent = text || '';
        return el;
    }

    function addError(text?: string): void {
        const el = document.createElement('div');
        el.className = 'msg bot error';
        el.setAttribute('role', 'alert');
        el.textContent = text || '';
        log.append(el);
        scroll();
    }

    function needsVerification(answer: { status: string }): boolean {
        return !config.signedIn && (answer.status === 'needs_verification' || answer.status === 'order_not_found');
    }

    function strong(text?: string): HTMLElement {
        const el = document.createElement('strong');
        el.textContent = text || '';
        return el;
    }

    function format(text?: string): string {
        return String(text || '').replace(':max', String(maxChars));
    }

    function autosize(): void {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 112) + 'px';
    }

    function scroll(): void {
        log.scrollTop = log.scrollHeight;
    }

    // Only what the bubble needs, so sessionStorage stays small.
    function slim(answer: AnswerPayload): StoredAnswer {
        return {
            status: answer.status,
            text: answer.text,
            citations: answer.citations || [],
            products: answer.products || [],
            orders: answer.orders || [],
            handoff_suggested: !!answer.handoff_suggested,
            request: Number.isInteger(answer.request) ? answer.request : null,
            rating: answer.rating === 'up' || answer.rating === 'down' ? answer.rating : null,
        };
    }

    function load(): WidgetState {
        const empty: WidgetState = { open: false, messages: [], pending: null, conversation: null, handoff: null, seen: [] };
        try {
            const saved = JSON.parse(sessionStorage.getItem(storageKey) || 'null') as Partial<WidgetState> | null;
            if (saved && Array.isArray(saved.messages)) {
                return {
                    ...empty,
                    open: !!saved.open,
                    messages: saved.messages.slice(-40),
                    pending: saved.pending || null,
                    conversation: typeof saved.conversation === 'string' ? saved.conversation : null,
                    handoff: typeof saved.handoff === 'string' ? saved.handoff : null,
                    seen: Array.isArray(saved.seen) ? saved.seen : [],
                };
            }
        } catch {
            // storage unavailable or corrupt
        }
        return empty;
    }

    function save(): void {
        try {
            sessionStorage.setItem(
                storageKey,
                JSON.stringify({
                    open: state.open,
                    messages: state.messages.slice(-40),
                    pending: state.pending,
                    conversation: state.conversation,
                    handoff: state.handoff,
                    seen: state.seen.slice(-100),
                }),
            );
        } catch {
            // storage full or disabled: the chat still works for this page
        }
    }
}

function link(url: string | null | undefined, text?: string): HTMLAnchorElement | null {
    const href = safeUrl(url);
    if (!href || !text) return null;
    const a = document.createElement('a');
    a.href = href;
    a.textContent = text;
    if (new URL(href, location.href).origin !== location.origin) {
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
    }
    return a;
}

function safeUrl(url: unknown): string | null {
    if (typeof url !== 'string' || url === '') return null;
    try {
        const parsed = new URL(url, location.href);
        return parsed.protocol === 'https:' || parsed.protocol === 'http:' ? parsed.href : null;
    } catch {
        return null;
    }
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
else boot();
