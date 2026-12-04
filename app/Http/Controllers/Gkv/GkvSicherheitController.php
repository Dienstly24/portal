<?php

namespace App\Http\Controllers\Gkv;

use App\Http\Controllers\Controller;
use App\Models\KundenZugriff;
use App\Models\SicherheitsAlarm;
use Illuminate\Http\Request;

/** Sicherheitsalarme + Zugriffsprotokoll - nur admin. */
class GkvSicherheitController extends Controller
{
    public function index(Request $request)
    {
        $alarme = SicherheitsAlarm::with('user:id,name,role')
            ->when(! $request->boolean('alle'), fn ($q) => $q->whereNull('erledigt_at'))
            ->orderByDesc('id')->paginate(50)->withQueryString();
        $zugriffe = KundenZugriff::with('user:id,name')->orderByDesc('id')->limit(100)->get();

        return view('admin.gkv.sicherheit', compact('alarme', 'zugriffe'));
    }

    public function erledigt(Request $request, int $id)
    {
        $a = SicherheitsAlarm::findOrFail($id);
        if (! $a->erledigt_at) {
            $a->forceFill(['erledigt_at' => now(), 'erledigt_von' => $request->user()->id])->save();
        }

        return back()->with('success', 'Alarm als erledigt markiert.');
    }
}
