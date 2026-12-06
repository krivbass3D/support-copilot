<?php

return [
    'label' => 'Support request',
    'plural_label' => 'Support requests',
    'status' => [
        'open' => 'Open',
        'in_progress' => 'In progress',
        'resolved' => 'Resolved',
    ],
    'reason' => [
        'button' => 'Requested by the customer',
        'suggested' => 'After the assistant suggested it',
    ],
    'customer' => [
        'user' => 'Customer',
        'guest' => 'Guest',
        'anonymous' => 'Anonymous',
    ],
    'roles' => [
        'user' => 'Customer',
        'assistant' => 'Assistant',
        'operator' => 'Operator',
    ],
    'fields' => [
        'status' => 'Status',
        'last_question' => 'Last question',
        'customer' => 'Customer',
        'locale' => 'Language',
        'assignee' => 'Assignee',
        'requested_at' => 'Requested at',
        'reason' => 'Reason',
        'email' => 'Contact e-mail',
        'note' => 'Customer message',
        'reply' => 'Reply',
    ],
    'sections' => [
        'request' => 'Request',
        'transcript' => 'Transcript',
    ],
    'transcript_hint' => 'Personal data in customer messages is masked ([EMAIL], [PHONE] …).',
    'sources' => 'Sources',
    'no_messages' => 'No messages yet.',
    'actions' => [
        'take' => 'Take',
        'reply' => 'Reply',
        'resolve' => 'Resolve',
        'reopen' => 'Reopen',
    ],
    'reply_hint' => 'The reply is e-mailed to :email and shown in the customer\'s chat.',
    'reply_hint_no_email' => 'No contact e-mail: the reply is only shown in the customer\'s chat.',
    'notifications' => [
        'taken' => 'Request taken',
        'replied' => 'Reply sent',
        'replied_widget_only' => 'Reply saved (shown in the chat only, no e-mail sent)',
        'resolved' => 'Request resolved',
    ],
    'usage' => [
        'requests_today' => 'Assistant requests today',
        'answered_today' => 'Answered',
        'cost_today' => 'Estimated cost today',
        'of_budget' => ':percent % of the daily limit (:limit €)',
        'no_budget' => 'No daily limit set',
    ],
    'log' => [
        'label' => 'Assistant request',
        'plural_label' => 'Assistant log',
        'today' => 'Today only',
        'tokens_hint' => 'Input / output (LLM) / embeddings',
        'fields' => [
            'time' => 'Time',
            'question' => 'Question (masked)',
            'channel' => 'Channel',
            'tokens' => 'Tokens',
            'cost' => 'Cost',
            'duration' => 'Duration',
        ],
    ],
];
