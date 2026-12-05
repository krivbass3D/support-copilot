<?php

namespace Krivbass3d\SupportCopilot\Answering;

enum AnswerStatus: string
{
    /** The model answered from the sources; every kept sentence cites one. */
    case Answered = 'answered';

    /** Nothing relevant was found, or the sources did not cover the question. */
    case NotFound = 'not_found';

    /** The model could not be reached (rate limit, outage, missing key). */
    case Unavailable = 'unavailable';
}
