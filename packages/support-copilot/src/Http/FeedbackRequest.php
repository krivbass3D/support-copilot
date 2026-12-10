<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Krivbass3d\SupportCopilot\Models\Feedback;

/**
 * {conversation, request, rating: up|down, comment?, guest?: {order, email}}
 * to rate one answer of the conversation.
 */
class FeedbackRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'conversation' => ['required', 'string', 'alpha_num', 'max:64'],
            'request' => ['required', 'integer', 'min:1'],
            'rating' => ['required', 'string', Rule::in([Feedback::UP, Feedback::DOWN])],
            'comment' => ['nullable', 'string', 'max:'.(int) config('support-copilot.feedback.max_comment_chars', 500)],
            ...CustomerResolver::guestRules(),
        ];
    }

    public function conversationToken(): string
    {
        return (string) $this->validated('conversation');
    }

    public function requestId(): int
    {
        return (int) $this->validated('request');
    }

    public function rating(): string
    {
        return (string) $this->validated('rating');
    }

    /** Only a thumbs down keeps a comment. */
    public function comment(): ?string
    {
        $comment = trim((string) ($this->validated('comment') ?? ''));

        return $comment === '' || $this->rating() !== Feedback::DOWN ? null : $comment;
    }
}
