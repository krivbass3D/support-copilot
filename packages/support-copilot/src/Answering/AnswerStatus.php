<?php

namespace Krivbass3d\SupportCopilot\Answering;

enum AnswerStatus: string
{
    /** The model answered from the sources or order tools; every kept sentence cites one. */
    case Answered = 'answered';

    /** Nothing relevant was found, or the sources did not cover the question. */
    case NotFound = 'not_found';

    /** The question is about the customer's own order, but they are not signed in or verified. */
    case NeedsVerification = 'needs_verification';

    /** A guest's order number + e-mail did not match (never says which one). */
    case OrderNotFound = 'order_not_found';

    /** The model could not be reached (rate limit, outage, missing key). */
    case Unavailable = 'unavailable';

    /** A prompt injection was detected, or the answer failed the output check. */
    case Blocked = 'blocked';
}
