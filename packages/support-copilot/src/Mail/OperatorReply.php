<?php

namespace Krivbass3d\SupportCopilot\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Krivbass3d\SupportCopilot\Models\Message;

/**
 * An operator's reply to a handoff request, sent to the customer's
 * contact e-mail in the conversation's language.
 */
class OperatorReply extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly Message $reply) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: (string) __('support-copilot::mail.subject', ['shop' => $this->shopName()]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'support-copilot::mail.operator-reply',
            with: [
                'text' => $this->reply->content,
                'author' => $this->reply->author_name,
                'shop' => $this->shopName(),
            ],
        );
    }

    private function shopName(): string
    {
        return (string) config('support-copilot.answering.shop_name', config('app.name'));
    }
}
