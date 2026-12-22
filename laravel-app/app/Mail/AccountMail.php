<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Transactional account email (verification, reset, already-registered).
 * Sent synchronously so the raw recipient address is never written to the
 * MySQL queue table (spec §5.5).
 */
class AccountMail extends Mailable
{
    use Queueable;

    public function __construct(public string $template, public array $data) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __("mail.{$this->template}.subject"));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.account', with: ['template' => $this->template, 'data' => $this->data]);
    }
}
