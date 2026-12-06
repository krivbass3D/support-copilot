<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * {question, locale?, order?, email?, conversation?} for the JSON and the streaming endpoint.
 */
class AskRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:3', 'max:'.(int) config('support-copilot.answering.max_question_chars', 500)],
            'locale' => ['nullable', 'string', Rule::in($this->locales())],
            'order' => ['nullable', 'string', 'max:20', 'required_with:email'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'required_with:order'],
            'conversation' => ['nullable', 'string', 'alpha_num', 'max:64'],
        ];
    }

    public function question(): string
    {
        return (string) $this->validated('question');
    }

    public function conversationToken(): ?string
    {
        $token = $this->validated('conversation');

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function answerLocale(): string
    {
        return (string) ($this->validated('locale') ?? $this->locales()[0] ?? 'de');
    }

    /**
     * @return list<string>
     */
    private function locales(): array
    {
        return array_values((array) config('support-copilot.locales'));
    }
}
