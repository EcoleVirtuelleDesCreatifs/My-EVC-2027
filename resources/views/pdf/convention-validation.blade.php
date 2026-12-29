<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Avis de validation {{ $c->number }}</title>@include('pdf._style')</head><body>
@include('pdf._head')
<h1 style="text-align:center;margin-top:30px">Avis de validation de convention de stage</h1>
<p style="text-align:center" class="muted">Convention n° {{ $c->number }}</p>
<p style="margin-top:28px;font-size:12px">L'École Virtuelle des Créatifs a vérifié et validé, le {{ $c->validated_at->translatedFormat('j F Y') }}, la convention de stage suivante :</p>
<table class="t">
  <tr><th style="width:34%">Stagiaire</th><th>{{ $c->student->user->name }}</th></tr>
  <tr><td>Matricule</td><td>{{ $c->student->matricule }}</td></tr>
  <tr><td>Formation</td><td>{{ $c->formation->name }}</td></tr>
  <tr><td>Entreprise d'accueil</td><td>{{ $c->company_name }}@if ($c->infos['ent_adresse'] ?? null)<br>{{ $c->infos['ent_adresse'] }}@endif</td></tr>
  <tr><td>Représentée par</td><td>{{ $c->infos['ent_rep'] ?? '—' }}</td></tr>
  <tr><td>Dates du stage</td><td>du {{ $c->starts_on->translatedFormat('j F Y') }} au {{ $c->ends_on->translatedFormat('j F Y') }}</td></tr>
  <tr><td>Mode</td><td>{{ \App\Models\Convention::MODES[$c->infos['mode'] ?? ''] ?? '—' }}</td></tr>
  <tr><td>Tuteur en entreprise</td><td>{{ $c->infos['tuteur'] ?? '—' }}</td></tr>
  <tr><td>Dossier traité par</td><td>{{ \App\Models\Setting::get('convention_responsable') }}</td></tr>
</table>
<p style="font-size:12px">La convention prend effet à la date de cette validation. Cet avis accompagne la convention signée et déposée par le stagiaire sur MY EVC.</p>
<table style="width:100%;margin-top:24px"><tr>
  <td style="vertical-align:bottom"><img src="{{ public_path('assets/app/img/cachet.png') }}" style="height:100px" alt=""></td>
  <td class="right" style="vertical-align:bottom"><div class="sign" style="float:none;display:inline-block">Fait à Abidjan, le {{ $c->validated_at->translatedFormat('j F Y') }}@if ($sig = \App\Models\Convention::signatureConvention())<br><img src="{{ $sig }}" style="height:52px;margin-top:8px" alt="">@endif<div class="line" @if ($sig) style="margin-top:0" @endif>{{ \App\Models\Setting::get('convention_responsable') }}<br>{{ \App\Models\Setting::get('convention_fonction') }}</div></div></td>
</tr></table>
</body></html>
