<?php

namespace App\Mail;

use App\Models\Gkv\GkvAntrag;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mitgliedsantrag an die Kasse. Bewusst NICHT queued: der Status
 * "versendet" darf erst stehen, wenn die Mail wirklich raus ist.
 */
class GkvAntragMail extends Mailable
{
    /**
     * @param  list<array{name: string, inhalt: string, mime: string}>  $anhaenge  Antragsformular zuerst, dann die Nachweise
     */
    public function __construct(public GkvAntrag $antrag, private array $anhaenge)
    {
    }

    public function betreff(): string
    {
        return 'Mitgliedsantrag '.$this->antrag->vorgangsnummer.' - Vermittler-ID '.$this->antrag->vermittler_id_used;
    }

    public function mailText(): string
    {
        $liste = count($this->anhaenge) > 1
            ? "\n\nAnlagen:\n- ".implode("\n- ", array_column($this->anhaenge, 'name'))
            : '';

        return "Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie den Mitgliedsantrag mit der Vorgangsnummer "
            .$this->antrag->vorgangsnummer.".\nVermittler-ID: ".$this->antrag->vermittler_id_used.$liste
            ."\n\nBitte geben Sie bei Rueckfragen die Vorgangsnummer im Betreff an.\n\nMit freundlichen Gruessen\nDienstly24";
    }

    public function envelope(): Envelope
    {
        $antwort = (string) config('dienstly24.gkv_postfach');

        return new Envelope(subject: $this->betreff(), replyTo: $antwort !== '' ? [$antwort] : []);
    }

    public function content(): Content
    {
        return new Content(text: 'emails.gkv_text', with: ['text' => $this->mailText()]);
    }

    public function attachments(): array
    {
        return array_map(fn (array $a) => Attachment::fromData(fn () => $a['inhalt'], $a['name'])->withMime($a['mime']), $this->anhaenge);
    }
}
