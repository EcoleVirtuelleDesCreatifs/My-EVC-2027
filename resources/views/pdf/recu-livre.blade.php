@php($m = fn ($n) => number_format((int) $n, 0, ',', ' ').' FCFA')
@php($s = $a->student)
@php($x = $a->onlinePayment)
@php($total = $x ? $x->amount : $a->amount)
@php($le = $x?->paid_at ?? $a->decided_at ?? $a->updated_at)
<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Reçu {{ $a->reference() }}</title>@include('pdf._style')</head><body>
@include('pdf._head')
<table style="width:100%"><tr>
  <td><h1>Reçu d’achat de livre</h1><div class="muted">N° {{ $a->reference() }} — {{ $le->translatedFormat('j F Y à H\hi') }}</div></td>
  <td class="right"><div class="muted">Montant payé</div><div class="big">{{ $m($total) }}</div></td>
</tr></table>
<table class="t">
  <tr><th colspan="2">Acheteur</th></tr>
  <tr><td style="width:35%">Nom</td><td>{{ $a->acheteur() }}</td></tr>
  @if ($s)<tr><td>Matricule</td><td>{{ $s->matricule }}</td></tr>@endif
  <tr><td>E-mail</td><td>{{ $s?->user->email ?? $a->buyer_email }}</td></tr>
</table>
<table class="t">
  <tr><th>Désignation</th><th class="right" style="text-align:right">Montant</th></tr>
  <tr><td>{{ $a->resource->title }}<br><span class="muted">{{ $a->papier() ? 'Livre imprimé · '.$a->quantity.' exemplaire'.($a->quantity > 1 ? 's' : '') : $a->resource->categoryLabel().' · '.$a->resource->format }}</span></td><td class="right">{{ $m($a->amount) }}</td></tr>
  @if ($a->shipping)<tr><td>Livraison : {{ $a->delivery['zone'] ?? '' }}</td><td class="right">{{ $m($a->shipping) }}</td></tr>@endif
  @if ($total > $a->amount + $a->shipping)<tr><td>Frais de paiement en ligne</td><td class="right">{{ $m($total - $a->amount - $a->shipping) }}</td></tr>@endif
  <tr><td><b>Total payé</b></td><td class="right"><b>{{ $m($total) }}</b></td></tr>
</table>
<table class="t">
  <tr><th colspan="2">Paiement</th></tr>
  <tr><td style="width:35%">Moyen de paiement</td><td>{{ $x ? $x->moyen().' (en ligne, XPaye)' : $a->method }}</td></tr>
  @if ($x)<tr><td>Référence du paiement</td><td>{{ $x->reference }}</td></tr>@endif
  @if ($a->transaction_ref)<tr><td>Référence de transaction</td><td>{{ $a->transaction_ref }}</td></tr>@endif
  <tr><td>Statut</td><td>Payé</td></tr>
</table>
<div class="box">@if ($a->papier())@foreach (\App\Support\CommandePapier::lignes($a->delivery) as $k => $v){{ $k }} : {{ $v }}<br>@endforeach @else Ce livre est téléchargeable depuis {{ $s ? 'votre espace MY EVC' : 'le lien personnel reçu par e-mail' }}. Il est réservé à votre usage personnel.@endif</div>
<table style="width:100%;margin-top:26px"><tr>
  <td style="vertical-align:bottom"><img src="{{ public_path('assets/app/img/cachet.png') }}" style="height:96px" alt=""></td>
  <td class="right" style="vertical-align:bottom">
    <img src="{{ public_path('assets/app/img/signature.png') }}" style="height:46px;margin-bottom:2px" alt=""><br>
    <span style="display:inline-block;border-top:1px solid #14182B;padding-top:4px;min-width:220px">Le service financier<br>École Virtuelle des Créatifs</span>
  </td>
</tr></table>
</body></html>
