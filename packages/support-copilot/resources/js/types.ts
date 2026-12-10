// Shapes the widget gets from the server (Blade component or GET {prefix}/widget/config) and the ask endpoints.

type Texts<K extends string> = Partial<Record<K, string>>;

export interface WidgetStrings {
    title?: string;
    subtitle?: string;
    open?: string;
    close?: string;
    clear?: string;
    placeholder?: string;
    send?: string;
    notice?: string;
    privacy?: string;
    greeting?: string;
    source?: string;
    sources?: string;
    stage?: Texts<string>;
    handoff?: Texts<'open' | 'title' | 'intro' | 'email' | 'note' | 'note_required' | 'submit' | 'cancel' | 'done' | 'error' | 'suggest' | 'operator'>;
    feedback?: Texts<'question' | 'up' | 'down' | 'thanks' | 'comment' | 'send'>;
    error?: Texts<'network' | 'rate_limit' | 'daily_limit' | 'validation' | 'verify'>;
    verify?: Texts<'title' | 'order' | 'email' | 'submit' | 'or_login'>;
    product?: Texts<'details'>;
    order?: Texts<'placed' | 'total' | 'tracking' | 'details'>;
}

export interface WidgetConfig {
    endpoint: string;
    handoffEndpoint?: string | null;
    conversationEndpoint?: string | null;
    feedbackEndpoint?: string | null;
    feedbackMaxChars?: number;
    locale: string;
    signedIn?: boolean;
    maxChars?: number;
    privacyUrl?: string | null;
    loginUrl?: string | null;
    strings?: WidgetStrings;
}

export interface Citation {
    number: number;
    title: string;
    url: string;
    source?: string;
}

export interface Product {
    name: string;
    price?: string | null;
    availability?: string | null;
    availability_status?: string | null;
    url?: string | null;
}

export interface Shipment {
    carrier?: string | null;
    tracking_number?: string | null;
    status_label?: string | null;
}

export interface Order {
    reference: string;
    status?: string | null;
    status_label?: string | null;
    placed_at?: string | null;
    total?: string | null;
    url?: string | null;
    shipments?: Shipment[];
}

export type Rating = 'up' | 'down';

/** The "done" event of the ask stream. */
export interface AnswerPayload {
    status: string;
    text: string;
    citations?: Citation[];
    products?: Product[];
    orders?: Order[];
    handoff_suggested?: boolean;
    request?: number | null;
    rating?: Rating | null;
    conversation?: string;
}

/** What a bot bubble needs; kept in sessionStorage. */
export type StoredAnswer = Omit<AnswerPayload, 'conversation'>;

export type Message =
    | { role: 'user'; text: string }
    | { role: 'operator'; text: string; author: string }
    | { role: 'bot'; answer: StoredAnswer };

export interface Guest {
    order: string;
    email: string;
}

export interface WidgetState {
    open: boolean;
    messages: Message[];
    /** Question waiting for a guest check. */
    pending: string | null;
    conversation: string | null;
    handoff: string | null;
    /** Operator reply ids already shown. */
    seen: number[];
}
