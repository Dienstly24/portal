<?php

namespace App\Services\Gkv;

use App\Models\User;
use App\Services\Pdf\PdfDocument;
use App\Services\Pdf\PdfStamp;
use App\Services\Pdf\PdfStamper;
use App\Support\LocalTime;

/**
 * Jede heruntergeladene Datei traegt auf JEDER Seite, wer sie wann geholt
 * hat. Eine weitergegebene Kopie ist damit ihrer Quelle zuzuordnen (P5).
 */
class GkvWasserzeichen
{
    public static function text(User $user): string
    {
        $jetzt = LocalTime::for(now()) ?? now();

        return 'Heruntergeladen von: '.$user->name.' am '.$jetzt->format('d.m.Y').' um '.$jetzt->format('H:i').' Uhr';
    }

    public static function stempeln(string $pdf, User $user): string
    {
        $doc = PdfDocument::open($pdf);
        $stamper = new PdfStamper($doc);
        $text = self::text($user);
        foreach ($doc->pages() as $page) {
            $stamper->add(PdfStamp::text($page->index, $text, 18, $page->displayHeight() - 14, max(100.0, $page->displayWidth() - 36), 10, 7));
        }

        return $stamper->build();
    }
}
