<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class MemberOrientationReminder extends Mailable
{
    use Queueable;

    public function __construct(public string $uuid, public string $qrPng) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Important Notice: Collection of IEEE AIUB Student Branch Membership Kits',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.member-orientation-reminder',
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->qrPng, "{$this->uuid}.png")
                ->withMime('image/png'),
        ];
    }
}
