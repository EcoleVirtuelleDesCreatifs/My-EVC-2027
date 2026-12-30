<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Reçu {{ $p->receipt_number }}</title>@include('pdf._style')</head><body>
@include('pdf._head')
@php($s = $p->student)
<table style="width:100%"><tr>
  <td><h1>Reçu de paiement</h1><div class="muted">N° {{ $p->receipt_number }} — {{ $p->paid_on->translatedFormat('j F Y') }}</div></td>
  <td class="right"><div class="muted">Montant reçu</div><div class="big">{{ fcfa($p->amount) }}</div></td>
</tr></table>
<table class="t">
  <tr><th colspan="2">Étudiant</th></tr>
  <tr><td style="width:35%">Nom</td><td>{{ $s->user->name }}</td></tr>
  <tr><td>Matricule</td><td>{{ $s->matricule }}</td></tr>
  <tr><td>Formation(s)</td><td>{{ $s->formations->pluck('name')->implode(' + ') }}</td></tr>
</table>
<table class="t">
  <tr><th colspan="2">Paiement</th></tr>
  <tr><td style="width:35%">Mode</td><td>{{ $p->method }}</td></tr>
  @if ($p->publicTransactionRef())<tr><td>Référence de transaction</td><td>{{ $p->publicTransactionRef() }}</td></tr>@endif
  <tr><td>Enregistré par</td><td>{{ $p->recorder?->name ?? 'Service financier' }}</td></tr>
  @if ($p->note)<tr><td>Note</td><td>{{ $p->note }}</td></tr>@endif
</table>
<div class="box">Total de la formation : <b>{{ fcfa($s->totalDue() - $s->penalties()) }}</b>@if ($s->penalties()) · Pénalité de retard : <b>{{ fcfa($s->penalties()) }}</b>@endif · Total réglé à ce jour : <b>{{ fcfa($s->totalPaid()) }}</b> · Reste à payer : <b>{{ fcfa($s->balance()) }}</b></div>
@if (($n = $s->nextSchedule()) && ! $n->isPenalty())<div class="box">Prochain versement : <b>{{ fcfa($n->remaining()) }}</b> ({{ $n->label }}). {{ \App\Services\PenaltyService::rappelDate($n) }}</div>@endif
<table style="width:100%;margin-top:30px"><tr>
  <td style="vertical-align:bottom"><img src="{{ public_path('assets/app/img/cachet.png') }}" style="height:96px" alt=""></td>
  <td class="right" style="vertical-align:bottom">
    <img src="{{ public_path('assets/app/img/signature.png') }}" style="height:46px;margin-bottom:2px" alt=""><br>
    <span style="display:inline-block;border-top:1px solid #14182B;padding-top:4px;min-width:220px">Le service financier<br>École Virtuelle des Créatifs</span>
  </td>
</tr></table>
</body></html>
