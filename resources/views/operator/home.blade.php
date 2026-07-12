@extends('operator.layout') @section('heading','Ciao, '.$operator->name) @section('content')
<p class="muted">{{ now()->translatedFormat('l d F Y') }}</p>
@forelse($interventions as $item)<div class="card"><span class="badge">{{ $item->status->value }}</span><h2>{{ $item->title }}</h2><p>{{ $item->site->name }}<br><span class="muted">{{ $item->scheduled_start->format('H:i') }}–{{ $item->scheduled_end->format('H:i') }}</span></p><a class="btn" href="{{ route('operator.interventions.show',['intervention'=>$item]) }}">Apri intervento</a></div>@empty<div class="card">Nessun intervento previsto oggi.</div>@endforelse
<form method="post" action="{{ route('operator.logout') }}">@csrf<button class="btn alt">Esci</button></form>
@endsection
