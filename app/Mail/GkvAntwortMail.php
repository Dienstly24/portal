<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Antwort eines Mitarbeiters an die Kasse - von Hand geschrieben und abgeschickt. */
class GkvAntwortMail extends Mailable
{
    public function __construct(private string $betreff, private string $inhalt)
    {
    }

    public function envelope(): Envelope
    {
        $antwort = (string) config('dienstly24.gkv_postfach');

        return new Envelope(subject: $this->betreff, replyTo: $antwort !== '' ? [$antwort] : []);
    }

    public function content(): Content
    {
        return new Content(text: 'emails.gkv_text', with: ['text' => $this->inhalt]);
    }
}
