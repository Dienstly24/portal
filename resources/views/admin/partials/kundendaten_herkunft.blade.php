{{-- Herkunft/Status EINES Kundenfelds (Phase 3c). $h aus
     Kundendatenblatt::herkunft(), $person = '' (Kunde) oder ID des
     Familienmitglieds. Ein Widerspruch zeigt den Dokumentwert daneben -
     die Akte aendert sich nur auf ausdrueckliche Entscheidung. $details =
     false zeigt nur das Etikett (die Entscheidung steht im Hinweis oben). --}}
<span class="kd-herkunft kd-herkunft-{{ $h['status'] }}" title="{{ $h['quelle'] }}">{{ $h['label'] }}</span>
@if($nurEtikett ?? false)
@elseif($h['status'] === \App\Services\Kundendaten\FeldHerkunft::WIDERSPRUCH && ($details ?? true))
<span class="kd-widerspruch" data-kd-herkunft-feld="{{ $h['feld'] }}" data-kd-person="{{ $person ?? '' }}">
    <span class="kd-widerspruch-text">{{ $h['quelle'] }}: <b>{{ $h['abweichend'] }}</b></span>
    <button type="button" class="kd-herkunft-knopf" data-aktion="bestaetigen" title="Der gespeicherte Wert ist richtig">Akte stimmt</button>
    @if($h['uebernehmbar'])
    <button type="button" class="kd-herkunft-knopf" data-aktion="uebernehmen" title="Den Wert aus dem Dokument übernehmen">Dokumentwert übernehmen</button>
    @endif
</span>
@elseif($h['status'] === \App\Services\Kundendaten\FeldHerkunft::UNKLAR)
<button type="button" class="kd-herkunft-knopf" data-kd-herkunft-feld="{{ $h['feld'] }}" data-kd-person="{{ $person ?? '' }}" data-aktion="bestaetigen" title="Wert geprüft und richtig">Bestätigen</button>
@endif
