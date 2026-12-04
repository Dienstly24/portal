<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\ErkennungKorrektur;
use Illuminate\View\View;

/**
 * Auswertung der Erkennungs-Korrekturen (/admin/erkennung-korrekturen) -
 * nur admin/manager, REIN LESEND.
 *
 * Beantwortet: wo irrt die Erkennung, und wie oft? Gezeigt werden nur
 * Zaehlungen und bei Typ-Korrekturen die Typen (keine Personendaten);
 * Feld- und Personenwerte bleiben verschluesselt und erscheinen hier nie.
 */
class ErkennungKorrekturController extends Controller
{
    public const TAGE = 90;

    public function index(): View
    {
        $seit = now()->subDays(self::TAGE);

        $jeArt = ErkennungKorrektur::where('created_at', '>=', $seit)
            ->selectRaw('art, count(*) as anzahl')->groupBy('art')->pluck('anzahl', 'art')->all();

        // Typ-Korrekturen: erkannter Typ -> gewaehlter Typ. Der neue Wert ist
        // verschluesselt gespeichert und wird hier nur fuer bekannte TYPEN
        // ausgegeben (nie ein Freitext).
        $typWechsel = [];
        ErkennungKorrektur::where('created_at', '>=', $seit)
            ->where('art', ErkennungKorrektur::ART_TYP)
            ->latest('id')->limit(2000)->get(['erkannter_typ', 'neuer_wert', 'layout'])
            ->each(function (ErkennungKorrektur $k) use (&$typWechsel) {
                $neu = (string) $k->neuer_wert;
                if (! isset(Document::AI_TYPES[$neu])) {
                    return;
                }
                $alt = (string) ($k->erkannter_typ ?? 'sonstiges');
                $schluessel = $alt.'>'.$neu;
                $typWechsel[$schluessel] ??= ['alt' => $alt, 'neu' => $neu, 'anzahl' => 0, 'layouts' => []];
                $typWechsel[$schluessel]['anzahl']++;
                if ($k->layout) {
                    $typWechsel[$schluessel]['layouts'][$k->layout] = true;
                }
            });
        usort($typWechsel, fn ($a, $b) => $b['anzahl'] <=> $a['anzahl']);

        $beziehungen = ErkennungKorrektur::where('created_at', '>=', $seit)
            ->whereIn('art', [ErkennungKorrektur::ART_PERSON, ErkennungKorrektur::ART_ZUORDNUNG])
            ->selectRaw('feld, count(*) as anzahl')->groupBy('feld')->pluck('anzahl', 'feld')->all();

        return view('admin.erkennung_korrekturen', [
            'tage' => self::TAGE,
            'jeArt' => $jeArt,
            'typWechsel' => array_slice($typWechsel, 0, 30),
            'beziehungen' => $beziehungen,
            'typen' => Document::AI_TYPES,
        ]);
    }
}
