// Styles and icons of the chat widget (inside its Shadow DOM).

export const CSS = `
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

export const ICON_CHAT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/></svg>';
export const ICON_CLOSE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
export const ICON_PERSON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>';
export const ICON_TRASH = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>';

export const ICON_UP = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 10v11H3V10h4Zm0 0 4-7a3 3 0 0 1 3 3v3h5a2 2 0 0 1 2 2.3l-1.4 8A2 2 0 0 1 17.6 21H7"/></svg>';
export const ICON_DOWN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 14V3h4v11h-4Zm0 0-4 7a3 3 0 0 1-3-3v-3H5a2 2 0 0 1-2-2.3l1.4-8A2 2 0 0 1 6.4 3H17"/></svg>';
