<?php

return [
    'label' => 'Support-Anfrage',
    'plural_label' => 'Support-Anfragen',
    'status' => [
        'open' => 'Offen',
        'in_progress' => 'In Bearbeitung',
        'resolved' => 'Erledigt',
    ],
    'reason' => [
        'button' => 'Vom Kunden angefordert',
        'suggested' => 'Nach Vorschlag des Assistenten',
    ],
    'customer' => [
        'user' => 'Kunde',
        'guest' => 'Gast',
        'anonymous' => 'Anonym',
    ],
    'roles' => [
        'user' => 'Kunde',
        'assistant' => 'Assistent',
        'operator' => 'Mitarbeiter',
    ],
    'fields' => [
        'status' => 'Status',
        'last_question' => 'Letzte Frage',
        'customer' => 'Kunde',
        'locale' => 'Sprache',
        'assignee' => 'Bearbeiter',
        'requested_at' => 'Angefragt am',
        'reason' => 'Anlass',
        'email' => 'Kontakt-E-Mail',
        'note' => 'Nachricht des Kunden',
        'reply' => 'Antwort',
    ],
    'sections' => [
        'request' => 'Anfrage',
        'transcript' => 'Verlauf',
    ],
    'transcript_hint' => 'Persönliche Daten in Kundennachrichten sind maskiert ([EMAIL], [PHONE] …).',
    'sources' => 'Quellen',
    'no_messages' => 'Noch keine Nachrichten.',
    'actions' => [
        'take' => 'Übernehmen',
        'reply' => 'Antworten',
        'resolve' => 'Erledigt',
        'reopen' => 'Wieder öffnen',
    ],
    'reply_hint' => 'Die Antwort geht per E-Mail an :email und erscheint im Chat des Kunden.',
    'reply_hint_no_email' => 'Keine Kontakt-E-Mail: die Antwort erscheint nur im Chat des Kunden.',
    'notifications' => [
        'taken' => 'Anfrage übernommen',
        'replied' => 'Antwort gesendet',
        'replied_widget_only' => 'Antwort gespeichert (nur im Chat sichtbar, keine E-Mail gesendet)',
        'resolved' => 'Anfrage erledigt',
    ],
    'usage' => [
        'requests_today' => 'Anfragen an den Assistenten heute',
        'answered_today' => 'Davon beantwortet',
        'cost_today' => 'Geschätzte Kosten heute',
        'of_budget' => ':percent % vom Tageslimit (:limit €)',
        'no_budget' => 'Kein Tageslimit gesetzt',
    ],
    'log' => [
        'label' => 'Assistent-Anfrage',
        'plural_label' => 'Assistent-Log',
        'today' => 'Nur heute',
        'tokens_hint' => 'Eingabe / Ausgabe (LLM) / Embeddings',
        'fields' => [
            'time' => 'Zeit',
            'question' => 'Frage (maskiert)',
            'channel' => 'Kanal',
            'tokens' => 'Tokens',
            'cost' => 'Kosten',
            'duration' => 'Dauer',
        ],
    ],
];
