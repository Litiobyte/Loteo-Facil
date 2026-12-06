<?php

namespace App\Mail;

use App\Models\CommunicationRecipient;
use App\Models\CommunitySetting;
use App\Support\MailBranding;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class CommunicationMail extends Mailable
{
    use Queueable, SerializesModels;

    public Carbon $calculatedAt;

    public function __construct(public CommunicationRecipient $recipient, public array $balance)
    {
        $this->calculatedAt = now();
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), CommunitySetting::displayName()),
            subject: $this->recipient->communication->subject,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'mail.communication',
            with: ['brand' => app(MailBranding::class)->data()],
        );
    }
}
