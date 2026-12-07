<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * {conversation?, locale?, email?, note?, reason?, guest?: {order, email}} for a handoff request.
 * Signed-in customers need no e-mail (the account's is used); a new
 * conversation needs a note, so the operator knows what it is about.
 */
class HandoffRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'conversation' => ['nullable', 'string', 'alpha_num', 'max:64'],
            'locale' => ['nullable', 'string', Rule::in(array_values((array) config('support-copilot.locales')))],
            'email' => [$this->user() === null ? 'required' : 'nullable', 'string', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:'.(int) config('support-copilot.handoff.max_note_chars', 1000)],
            'reason' => ['nullable', 'string', Rule::in(['button', 'suggested'])],
            ...CustomerResolver::guestRules(),
        ];
    }

    public function conversationToken(): ?string
    {
        $token = $this->validated('conversation');

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function contactEmail(): ?string
    {
        $email = trim((string) ($this->validated('email') ?? ''));

        if ($email === '' && $this->user() !== null) {
            $email = (string) ($this->user()->getAttribute('email') ?? '');
        }

        return $email === '' ? null : $email;
    }

    public function note(): ?string
    {
        $note = trim((string) ($this->validated('note') ?? ''));

        return $note === '' ? null : $note;
    }

    public function reason(): string
    {
        return (string) ($this->validated('reason') ?? 'button');
    }

    public function answerLocale(): string
    {
        $locales = array_values((array) config('support-copilot.locales'));

        return (string) ($this->validated('locale') ?? $locales[0] ?? 'de');
    }
}
