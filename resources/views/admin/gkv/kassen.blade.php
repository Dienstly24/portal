@extends('layouts.admin')
@section('content')
<h1 class="page-title">Krankenkassen</h1>
<div class="page-sub">Universal-Engine: alles Kassenspezifische steht hier, nicht im Code. Eine Kasse ist erst nach Aktivierung wählbar.</div>
@include('admin.gkv._nav')
<div class="card">
    <table class="table">
        <thead><tr><th>Kasse</th><th>Versandweg</th><th>Antrags-Adresse</th><th>Tarife</th><th>Aktiv</th></tr></thead>
        <tbody>
        @foreach($kassen as $k)
            <tr data-row-nav="{{ route('admin.gkv.kasse.show', $k->id) }}">
                <td><a href="{{ route('admin.gkv.kasse.show', $k->id) }}" style="font-weight:600;">{{ $k->name }}</a> <span class="muted">{{ $k->kurzname }}</span></td>
                <td>{{ $k->versandweg }}</td>
                <td class="muted">{{ $k->antrag_email ?: '–' }}</td>
                <td>{{ $k->tarife_count }}</td>
                <td>{{ $k->aktiv ? 'ja' : 'nein' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
