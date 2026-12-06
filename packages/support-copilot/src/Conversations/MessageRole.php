<?php

namespace Krivbass3d\SupportCopilot\Conversations;

enum MessageRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
    case Operator = 'operator';
}
