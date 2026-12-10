/*
 * Support Copilot chat widget. No dependencies, no build step.
 *
 * Mounts on #support-copilot-widget (config in data-config, see the Blade
 * component), renders inside a Shadow DOM so the shop's CSS cannot leak in,
 * and reads answers from POST {endpoint} as Server-Sent Events:
 * status → delta… → done (or error).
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
(() => {
    'use strict';

    const root = document.getElementById('support-copilot-widget');
    if (!root || root.dataset.mounted) return;
    root.dataset.mounted = '1';

    let config;
    try {
        config = JSON.parse(root.dataset.config || '{}');
    } catch {
        return;
    }

    const t = config.strings || {};
    const storageKey = 'support-copilot:' + config.locale;
    const state = load();
    let guest = null; // {order, email} after a guest check, memory only
    let busy = false;
    let pollTimer = null;

    const CSS = `
        :host { all: initial; }
        * { box-sizing: border-box; }
        .wrap { position: fixed; right: 1rem; bottom: 1rem; z-index: 2147483000;
            font: 15px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1c1917; }
        button { font: inherit; cursor: pointer; }
        .launcher { width: 3.5rem; height: 3.5rem; border-radius: 50%; border: 0; background: #0f766e; color: #fff;
            box-shadow: 0 6px 20px rgba(0,0,0,.25); display: grid; place-items: center; }
        .launcher:hover { background: #115e59; }
        .launcher svg { width: 1.6rem; height: 1.6rem; }
        .panel { position: absolute; right: 0; bottom: 4.25rem; width: min(24rem, calc(100vw - 2rem));
            height: min(36rem, calc(100vh - 6rem)); background: #fff; border-radius: 1rem; overflow: hidden;
            box-shadow: 0 12px 40px rgba(0,0,0,.25); display: flex; flex-direction: column; }
        .panel[hidden] { display: none; }
        header { background: #0f766e; color: #fff; padding: .75rem 1rem; display: flex; align-items: center; gap: .5rem; }
        header .titles { flex: 1; min-width: 0; }
        header h2 { margin: 0; font-size: 1rem; }
        header p { margin: 0; font-size: .8rem; opacity: .85; }
        .icon-btn { background: transparent; border: 0; color: inherit; padding: .3rem; border-radius: .4rem; line-height: 0; }
        .icon-btn:hover { background: rgba(255,255,255,.15); }
        .icon-btn svg { width: 1.2rem; height: 1.2rem; }
        .notice { font-size: .75rem; color: #57534e; background: #f5f5f4; padding: .4rem 1rem; margin: 0; }
        .notice a { color: #0f766e; }
        .log { flex: 1; overflow-y: auto; padding: 1rem; display: flex; flex-direction: column; gap: .75rem; }
        .msg { max-width: 88%; padding: .55rem .8rem; border-radius: .9rem; white-space: pre-wrap; overflow-wrap: anywhere; }
        .msg.user { align-self: flex-end; background: #0f766e; color: #fff; border-bottom-right-radius: .25rem; }
        .msg.bot { align-self: flex-start; background: #f5f5f4; border-bottom-left-radius: .25rem; }
        .msg.bot.blocked, .msg.bot.error { background: #fef3c7; }
        .msg sup a { color: #0f766e; text-decoration: none; font-weight: 600; padding: 0 .1rem; }
        .status { align-self: flex-start; font-size: .85rem; color: #57534e; display: flex; gap: .4rem; align-items: center; }
        .dots { display: inline-flex; gap: 3px; }
        .dots i { width: 5px; height: 5px; border-radius: 50%; background: #a8a29e; animation: b 1s infinite ease-in-out; }
        .dots i:nth-child(2) { animation-delay: .15s; } .dots i:nth-child(3) { animation-delay: .3s; }
        @keyframes b { 0%, 80%, 100% { opacity: .3; } 40% { opacity: 1; } }
        .extra { margin-top: .5rem; display: flex; flex-direction: column; gap: .4rem; white-space: normal; }
        .sources { font-size: .8rem; margin: 0; padding-left: 1.1rem; }
        .sources a { color: #0f766e; }
        .card { background: #fff; border: 1px solid #e7e5e4; border-radius: .6rem; padding: .5rem .65rem; font-size: .85rem; }
        .card strong { display: block; }
        .card a { color: #0f766e; font-size: .8rem; }
        .card .muted { color: #57534e; }
        .avail-in_stock { color: #15803d; } .avail-low_stock, .avail-preorder, .avail-backorder { color: #b45309; }
        .avail-out_of_stock { color: #b91c1c; }
        form.ask { border-top: 1px solid #e7e5e4; padding: .6rem; display: flex; gap: .5rem; align-items: flex-end; }
        textarea { flex: 1; resize: none; font: inherit; border: 1px solid #d6d3d1; border-radius: .6rem; padding: .5rem .6rem;
            max-height: 7rem; min-height: 2.5rem; color: inherit; }
        textarea:focus, input:focus { outline: 2px solid #0f766e; outline-offset: 0; border-color: transparent; }
        .send { background: #0f766e; color: #fff; border: 0; border-radius: .6rem; padding: .55rem .9rem; }
        .send:disabled { opacity: .5; cursor: default; }
        form.verify { background: #fff; border: 1px solid #e7e5e4; border-radius: .6rem; padding: .6rem; display: grid; gap: .4rem;
            align-self: stretch; font-size: .85rem; }
        form.verify label { display: grid; gap: .15rem; }
        form.verify input { font: inherit; border: 1px solid #d6d3d1; border-radius: .4rem; padding: .35rem .5rem; color: inherit; }
        form.verify .row { display: flex; gap: .6rem; align-items: center; }
        form.verify a { color: #0f766e; }
        form.verify textarea { max-height: none; min-height: 4rem; resize: vertical; }
        form.verify p { margin: 0; color: #57534e; }
        .link-btn { background: transparent; border: 0; padding: 0; color: #0f766e; text-decoration: underline; font-size: .85rem; text-align: left; }
        .msg.operator { align-self: flex-start; background: #fef3c7; border-bottom-left-radius: .25rem; }
        .msg .who { display: block; font-size: .75rem; font-weight: 600; color: #92400e; margin-bottom: .15rem; }
        .rating { display: flex; flex-direction: column; gap: .3rem; }
        .rate { display: flex; gap: .25rem; align-items: center; font-size: .8rem; color: #57534e; }
        .rate button { background: transparent; border: 1px solid transparent; border-radius: .4rem; padding: .1rem .3rem; line-height: 1;
            color: #78716c; }
        .rate button:hover { border-color: #d6d3d1; }
        .rate button[aria-pressed="true"] { color: #0f766e; border-color: #0f766e; background: #f0fdfa; }
        .rate button svg { width: 1rem; height: 1rem; display: block; }
        form.comment { display: flex; gap: .4rem; align-items: flex-end; }
        form.comment textarea { min-height: 2.2rem; font-size: .85rem; }
        form.comment .send { padding: .4rem .7rem; font-size: .85rem; }
        .sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
        @media (prefers-reduced-motion: reduce) { .dots i { animation: none; } }
    `;

    const ICON_CHAT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/></svg>';
    const ICON_CLOSE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
    const ICON_PERSON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>';
    const ICON_TRASH ='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>';

    const ICON_UP = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 10v11H3V10h4Zm0 0 4-7a3 3 0 0 1 3 3v3h5a2 2 0 0 1 2 2.3l-1.4 8A2 2 0 0 1 17.6 21H7"/></svg>';
    const ICON_DOWN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 14V3h4v11h-4Zm0 0-4 7a3 3 0 0 1-3-3v-3H5a2 2 0 0 1-2-2.3l1.4-8A2 2 0 0 1 6.4 3H17"/></svg>';
    // Answers worth rating: not the greeting, not verification prompts or errors.
    const RATEABLE = ['answered', 'not_found'];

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

    const $ = (selector) => shadow.querySelector(selector);
    const panel = $('.panel');
    const launcher = $('.launcher');
    const log = $('.log');
    const form = $('form.ask');
    const input = $('textarea');
    const send = $('.send');

    $('#sc-title').textContent = t.title || 'Support';
    $('.subtitle').textContent = t.subtitle || '';
    launcher.setAttribute('aria-label', t.open || 'Open chat');
    $('.close').setAttribute('aria-label', t.close || 'Close');
    $('.close').title = t.close || 'Close';
    $('.clear').setAttribute('aria-label', t.clear || 'Clear');
    $('.clear').title = t.clear || 'Clear';
    const person = $('.person');
    if (config.handoffEndpoint) {
        person.setAttribute('aria-label', t.handoff?.open || 'Talk to a person');
        person.title = t.handoff?.open || 'Talk to a person';
    } else {
        person.remove();
    }
    $('label.sr').textContent = t.placeholder || '';
    input.placeholder = t.placeholder || '';
    input.maxLength = config.maxChars || 500;
    send.textContent = t.send || 'Send';

    const notice = $('.notice');
    notice.textContent = (t.notice || '') + ' ';
    const privacy = link(config.privacyUrl, t.privacy);
    if (privacy) notice.append(privacy);

    render();
    if (state.open) toggle(true, false);

    launcher.addEventListener('click', () => toggle(panel.hidden));
    $('.close').addEventListener('click', () => toggle(false));
    $('.clear').addEventListener('click', () => {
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
        if (event.key === 'Escape' && !panel.hidden) toggle(false);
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
        if (question.length < 3 || question.length > (config.maxChars || 500)) {
            addError(format(t.error?.validation));
            return;
        }
        input.value = '';
        autosize();
        ask(question);
    });

    function toggle(open, focus = true) {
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
    function startPolling() {
        stopPolling();
        if (!state.conversation || !isHandoffOpen()) return;
        fetchReplies();
        pollTimer = setInterval(fetchReplies, 30000);
    }

    function stopPolling() {
        if (pollTimer) clearInterval(pollTimer);
        pollTimer = null;
    }

    function isHandoffOpen() {
        return state.handoff === 'open' || state.handoff === 'in_progress';
    }

    // A verified guest's conversation opens only with the same order again (server rule).
    function guestCheck() {
        return guest && !config.signedIn ? { guest: { order: guest.order, email: guest.email } } : {};
    }

    async function fetchReplies() {
        if (!state.conversation || !config.conversationEndpoint) return;
        try {
            const response = await fetch(config.conversationEndpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ conversation: state.conversation, ...guestCheck() }),
            });
            if (!response.ok) return;
            const data = await response.json();
            state.handoff = data.handoff || null;
            for (const reply of data.replies || []) {
                if (state.seen.includes(reply.id)) continue;
                state.seen.push(reply.id);
                const message = { role: 'operator', text: String(reply.text || ''), author: reply.author || '' };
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

    function showHandoffForm(reason) {
        if (!config.handoffEndpoint || busy) return;
        shadow.querySelector('form.handoff')?.remove();
        const hasQuestions = state.messages.some((message) => message.role === 'user');

        const el = document.createElement('form');
        el.className = 'verify handoff';
        el.noValidate = true;
        const intro = document.createElement('p');
        intro.textContent = t.handoff?.intro || '';
        el.append(strong(t.handoff?.title || ''), intro);

        let email = null;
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
            const body = { conversation: state.conversation, locale: config.locale, note: note.value.trim(), reason, ...guestCheck() };
            if (email) body.email = email.input.value.trim();
            if ((email && !/^\S+@\S+\.\S+$/.test(body.email)) || (!hasQuestions && body.note === '')) {
                addError(t.handoff?.error);
                return;
            }
            busy = true;
            submit.disabled = true;
            try {
                const response = await fetch(config.handoffEndpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify(body),
                });
                if (response.status === 422) throw new WidgetError(t.handoff?.error);
                if (response.status === 429) throw new WidgetError(t.error?.rate_limit);
                if (!response.ok) throw new WidgetError(t.error?.network);
                const data = await response.json();
                state.conversation = data.conversation || state.conversation;
                state.handoff = data.handoff || 'open';
                const answer = { status: 'answered', text: t.handoff?.done || '' };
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

    async function ask(question, verification = null) {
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
        let answer = null;

        const body = { question, locale: config.locale };
        if (state.conversation) body.conversation = state.conversation;
        const credentials = verification || guest;
        if (credentials && !config.signedIn) Object.assign(body, credentials);

        try {
            const response = await fetch(config.endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'text/event-stream' },
                credentials: 'same-origin',
                body: JSON.stringify(body),
            });

            if (response.status === 429) {
                const { code } = await response.json().catch(() => ({}));
                throw new WidgetError(code === 'daily_limit' ? t.error?.daily_limit : t.error?.rate_limit);
            }
            if (response.status === 422) {
                const fields = Object.keys((await response.json().catch(() => ({}))).errors || {});
                throw new WidgetError(fields.some((f) => f === 'order' || f === 'email') ? t.error?.verify : format(t.error?.validation));
            }
            if (!response.ok || !response.body) throw new WidgetError(t.error?.network);

            for await (const { event, data } of events(response.body)) {
                if (event === 'status') {
                    status.querySelector('span:last-child').textContent = t.stage?.[data.stage] || '';
                } else if (event === 'delta') {
                    if (!bubble.isConnected) {
                        status.remove();
                        log.append(bubble);
                    }
                    text += data.text || '';
                    bubble.textContent = text;
                    scroll();
                } else if (event === 'done') {
                    answer = data;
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
            bubble.replaceWith(botBubble(stored));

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

    // Parses a text/event-stream body into {event, data} objects.
    async function* events(stream) {
        const reader = stream.pipeThrough(new TextDecoderStream()).getReader();
        let buffer = '';
        for (;;) {
            const { value, done } = await reader.read();
            if (done) break;
            buffer += value.replace(/\r\n/g, '\n');
            let index;
            while ((index = buffer.indexOf('\n\n')) !== -1) {
                const block = buffer.slice(0, index);
                buffer = buffer.slice(index + 2);
                let event = 'message';
                const data = [];
                for (const line of block.split('\n')) {
                    if (line.startsWith('event:')) event = line.slice(6).trim();
                    else if (line.startsWith('data:')) data.push(line.slice(5).trimStart());
                }
                if (data.length === 0) continue;
                try {
                    yield { event, data: JSON.parse(data.join('\n')) };
                } catch {
                    // ignore malformed events
                }
            }
        }
    }

    function render() {
        log.replaceChildren();
        log.append(botBubble({ status: 'answered', text: t.greeting || '' }));
        for (const message of state.messages) {
            if (message.role === 'user') log.append(userBubble(message.text));
            else if (message.role === 'operator') log.append(operatorBubble(message));
            else log.append(botBubble(message.answer));
        }
        if (state.pending && !config.signedIn) log.append(verifyForm(state.pending));
    }

    function userBubble(text) {
        const el = document.createElement('div');
        el.className = 'msg user';
        el.textContent = text;
        return el;
    }

    function operatorBubble(message) {
        const el = document.createElement('div');
        el.className = 'msg operator';
        const who = document.createElement('span');
        who.className = 'who';
        who.textContent = [t.handoff?.operator || 'Team', message.author].filter(Boolean).join(' · ');
        el.append(who, document.createTextNode(message.text || ''));
        return el;
    }

    function botBubble(answer) {
        const el = document.createElement('div');
        el.className = 'msg bot' + (answer.status === 'blocked' ? ' blocked' : '');
        const citations = new Map((answer.citations || []).map((c) => [String(c.number), c]));

        // Text with [n] markers → superscript links to the cited source.
        const parts = String(answer.text || '').split(/(\[\d+\])/);
        for (const part of parts) {
            const match = /^\[(\d+)\]$/.exec(part);
            const citation = match && citations.get(match[1]);
            if (citation && safeUrl(citation.url)) {
                const sup = document.createElement('sup');
                const a = link(citation.url, match[1]);
                a.title = citation.title;
                a.setAttribute('aria-label', `${t.source || 'Source'} ${match[1]}: ${citation.title}`);
                sup.append(a);
                el.append(sup);
            } else if (part !== '') {
                el.append(document.createTextNode(match ? '' : part));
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
            extra.append(rating(answer));
        }

        if (extra.childElementCount > 0) el.append(extra);
        return el;
    }

    // Thumbs up / down; a thumbs down then offers an optional comment.
    function rating(answer) {
        const box = document.createElement('div');
        box.className = 'rating';
        const row = document.createElement('div');
        row.className = 'rate';
        const label = document.createElement('span');
        label.textContent = answer.rating ? (t.feedback?.thanks || 'Thank you!') : (t.feedback?.question || 'Helpful?');
        const buttons = {};
        for (const [value, icon, text] of [['up', ICON_UP, t.feedback?.up || 'Helpful'], ['down', ICON_DOWN, t.feedback?.down || 'Not helpful']]) {
            const button = document.createElement('button');
            button.type = 'button';
            button.innerHTML = icon;
            button.title = text;
            button.setAttribute('aria-label', text);
            button.setAttribute('aria-pressed', String(answer.rating === value));
            button.addEventListener('click', () => rate(value));
            buttons[value] = button;
        }
        row.append(label, buttons.up, buttons.down);
        box.append(row);

        async function rate(value, comment = null) {
            const ok = await sendFeedback(answer, value, comment);
            if (!ok) {
                label.textContent = t.error?.network || 'The connection failed.';
                return;
            }
            answer.rating = value;
            save();
            label.textContent = t.feedback?.thanks || 'Thank you!';
            for (const [key, button] of Object.entries(buttons)) button.setAttribute('aria-pressed', String(key === value));
            box.querySelector('form.comment')?.remove();
            if (value === 'down' && comment === null) box.append(commentForm((text) => rate('down', text)));
            scroll();
        }

        return box;
    }

    function commentForm(onSubmit) {
        const form = document.createElement('form');
        form.className = 'comment';
        const area = document.createElement('textarea');
        area.rows = 1;
        area.maxLength = config.feedbackMaxChars || 500;
        area.placeholder = t.feedback?.comment || 'What was wrong? (optional)';
        area.setAttribute('aria-label', area.placeholder);
        const submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = 'send';
        submit.textContent = t.feedback?.send || 'Send';
        form.append(area, submit);
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (area.value.trim() === '') {
                form.remove();
                return;
            }
            submit.disabled = true;
            onSubmit(area.value.trim());
        });
        return form;
    }

    async function sendFeedback(answer, value, comment) {
        if (!state.conversation) return false;
        try {
            const response = await fetch(config.feedbackEndpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ conversation: state.conversation, request: answer.request, rating: value, comment, ...guestCheck() }),
            });
            return response.ok;
        } catch {
            return false;
        }
    }

    function productCard(product) {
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

    function orderCard(order) {
        const card = document.createElement('div');
        card.className = 'card';
        card.append(strong(`${order.reference} · ${order.status_label || order.status || ''}`));
        const meta = document.createElement('div');
        meta.className = 'muted';
        meta.textContent = [
            order.placed_at ? `${t.order?.placed || ''} ${order.placed_at}` : '',
            order.total ? `${t.order?.total || ''} ${order.total}` : '',
        ].filter(Boolean).join(' · ');
        card.append(meta);
        for (const shipment of order.shipments || []) {
            const line = document.createElement('div');
            line.textContent = [
                t.order?.tracking || '',
                shipment.carrier,
                shipment.tracking_number,
                shipment.status_label ? `(${shipment.status_label})` : '',
            ].filter(Boolean).join(' ');
            card.append(line);
        }
        const a = link(order.url, t.order?.details);
        if (a) card.append(a);
        return card;
    }

    function verifyForm(question) {
        const el = document.createElement('form');
        el.className = 'verify';
        el.noValidate = true;
        const title = strong(t.verify?.title || '');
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
            ask(question, credentials);
        });
        queueMicrotask(() => order.input.focus());
        return el;
    }

    function field(labelText, type, placeholder, autocomplete) {
        const label = document.createElement('label');
        label.append(document.createTextNode(labelText || ''));
        const input = document.createElement('input');
        input.type = type;
        input.placeholder = placeholder;
        input.autocomplete = autocomplete;
        input.maxLength = type === 'email' ? 255 : 20;
        label.append(input);
        return { label, input };
    }

    function statusLine(text) {
        const el = document.createElement('div');
        el.className = 'status';
        el.setAttribute('role', 'status');
        el.innerHTML = '<span class="dots" aria-hidden="true"><i></i><i></i><i></i></span><span></span>';
        el.querySelector('span:last-child').textContent = text || '';
        return el;
    }

    function addError(text) {
        const el = document.createElement('div');
        el.className = 'msg bot error';
        el.setAttribute('role', 'alert');
        el.textContent = text || '';
        log.append(el);
        scroll();
    }

    function needsVerification(answer) {
        return !config.signedIn && (answer.status === 'needs_verification' || answer.status === 'order_not_found');
    }

    function strong(text) {
        const el = document.createElement('strong');
        el.textContent = text || '';
        return el;
    }

    function link(url, text) {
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

    function safeUrl(url) {
        if (typeof url !== 'string' || url === '') return null;
        try {
            const parsed = new URL(url, location.href);
            return parsed.protocol === 'https:' || parsed.protocol === 'http:' ? parsed.href : null;
        } catch {
            return null;
        }
    }

    function format(text) {
        return String(text || '').replace(':max', String(config.maxChars || 500));
    }

    function autosize() {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 112) + 'px';
    }

    function scroll() {
        log.scrollTop = log.scrollHeight;
    }

    // Only what the bubble needs, so sessionStorage stays small.
    function slim(answer) {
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

    function load() {
        const empty = { open: false, messages: [], pending: null, conversation: null, handoff: null, seen: [] };
        try {
            const saved = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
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

    function save() {
        try {
            sessionStorage.setItem(storageKey, JSON.stringify({
                open: state.open,
                messages: state.messages.slice(-40),
                pending: state.pending,
                conversation: state.conversation,
                handoff: state.handoff,
                seen: state.seen.slice(-100),
            }));
        } catch {
            // storage full or disabled: the chat still works for this page
        }
    }

    function WidgetError(message) {
        this.message = message;
    }
})();
