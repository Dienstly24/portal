@extends('layouts.admin')
@section('content')
<h1 class="page-title">Krankenkasse anlegen</h1>
<div class="page-sub">Die Kasse entsteht INAKTIV. Danach: Kontakte, Vermittler-ID, Formular (hochladen, testen, freigeben) - erst dann lässt sie sich aktivieren.</div>
@include('admin.gkv._nav')
<div class="card" style="max-width:760px;">
    <form method="POST" action="{{ route('admin.gkv.kassen.store') }}" enctype="multipart/form-data">
        @csrf
        @include('admin.gkv._stammdaten_felder', ['kasse' => null])
        <button class="btn btn-primary" type="submit">Anlegen</button>
        <a href="{{ route('admin.gkv.kassen') }}" class="btn btn-ghost">Abbrechen</a>
    </form>
</div>
@endsection
