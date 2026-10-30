<?php

namespace App\Mail;

use App\Models\Reminder;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reminder $reminder, public string $matterUrl) {}

    /**
     * The subject shows on phone lock screens and in notification previews, so it
     * carries no client names — only the matter reference.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->reminder->whenLabel()}: {$this->reminder->kind()} on matter {$this->reminder->matter->reference}",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.reminder');
    }
}
