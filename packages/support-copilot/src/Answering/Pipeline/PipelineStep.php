<?php

namespace Krivbass3d\SupportCopilot\Answering\Pipeline;

use Krivbass3d\SupportCopilot\Answering\Answer;

/**
 * One step of the answer pipeline: Guard → Retrieve → Generate → Verify.
 * A step either fills the context for the next one (null) or ends the
 * pipeline with an answer; AnswerService then records the step's name
 * as debug "stage" next to the "reason" the step gave.
 */
interface PipelineStep
{
    public function name(): string;

    public function handle(AnswerContext $context): ?Answer;
}
