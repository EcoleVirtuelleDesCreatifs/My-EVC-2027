@php($ouvert = in_array($x->status, \App\Models\OnlinePayment::OUVERTS, true))
@php([$icone, $ton, $titre, $texte] = match (true) {
    $x->status === 'reussi' && ! $x->livemode => ['fa-flask', 'warn', 'Paiement d’essai réussi', 'La liaison avec XPaye fonctionne. Aucun argent n’a été reçu et rien n’a été enregistré.'],
    $x->status === 'reussi' && $x->kind === 'formation' => ['fa-circle-check', 'ok', 'Merci, votre versement est enregistré', 'Votre solde est à jour et votre reçu est disponible.'],
    $x->status === 'reussi' && $x->support === 'papier' => ['fa-circle-check', 'ok', 'Merci, votre commande est confirmée', 'Nous préparons votre livre. Vous serez prévenu par e-mail de la suite.'],
    $x->status === 'reussi' => ['fa-circle-check', 'ok', 'Merci, votre livre est disponible', 'Votre paiement est confirmé. Vous pouvez télécharger votre livre maintenant.'],
    $x->status === 'a_verifier' => ['fa-circle-exclamation', 'warn', 'Paiement reçu, à vérifier', 'L’EVC est prévenue et vous répondra. Ne payez pas une seconde fois.'],
    $ouvert => ['fa-hourglass-half', 'lav', 'Confirmation en attente', 'Si vous venez de valider sur votre téléphone, patientez : cette page se met à jour toute seule. Ne payez pas une seconde fois.'],
    default => ['fa-circle-xmark', 'bad', 'Le paiement n’a pas abouti', 'Rien n’a été enregistré. Vous pouvez réessayer.'],
})
<div class="pay-retour" @if ($ouvert) wire:poll.6s="verifier" @endif>
  <section class="panel"><div class="panel-b" role="status">
    <span class="pay-ico p-{{ $ton }}"><i class="fa-solid {{ $icone }}" aria-hidden="true"></i></span>
    <h2>{{ $titre }}</h2><p>{{ $texte }}</p>
    <div class="lib-dl text-start">
      <div class="lib-dl-row"><span>Objet</span><b>{{ $x->objet() }}</b></div>
      @if ($x->amount > $x->prix() || $x->penalty)<div class="lib-dl-row"><span>{{ $x->kind === 'formation' ? 'Montant de la tranche' : 'Prix du livre' }}</span><b>{{ fcfa($x->prix() - $x->penalty - $x->shipping) }}</b></div>
      @if ($x->penalty)<div class="lib-dl-row"><span>Pénalité de retard</span><b>{{ fcfa($x->penalty) }}</b></div>@endif
      @if ($x->shipping)<div class="lib-dl-row"><span>Livraison</span><b>{{ fcfa($x->shipping) }}</b></div>@endif
      <div class="lib-dl-row"><span>Frais de paiement en ligne</span><b>{{ fcfa($x->amount - $x->prix()) }}</b></div>@endif
      <div class="lib-dl-row"><span>Total</span><b>{{ fcfa($x->amount) }}</b></div>
      @if ($x->support === 'papier')@foreach (\App\Support\CommandePapier::lignes($x->delivery) as $k => $v)<div class="lib-dl-row"><span>{{ $k }}</span><b>{{ $v }}</b></div>@endforeach @endif
      @if ($x->method)<div class="lib-dl-row"><span>Moyen</span><b>{{ $x->moyen() }}</b></div>@endif
      <div class="lib-dl-row"><span>Référence</span><b class="mono">{{ $x->reference }}</b></div>
    </div>
    <div class="d-flex flex-wrap gap-2 justify-content-center mt-4">
      @if ($x->status === 'reussi' && $x->livemode && $x->resource && $x->support !== 'papier')<a class="btn btn-primary" href="{{ route('etudiant.ressource', $x->resource) }}"><i class="fa-solid fa-download"></i>Télécharger mon livre</a>@endif
      @if ($x->payment)<a class="btn btn-primary" href="{{ route('pdf.recu', $x->payment) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>Mon reçu</a>@endif
      @if ($x->purchase)<a class="btn btn-ghost" href="{{ route('pdf.recu.livre', $x->purchase) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>Mon reçu</a>@endif
      @if ($x->status === 'cree' && $x->expires_at?->isFuture())<a class="btn btn-primary" href="{{ $x->checkout_url }}">Reprendre le paiement</a>@endif
      @if ($x->kind === 'formation')<a class="btn btn-ghost" href="{{ route('etudiant.paiements') }}" wire:navigate>Mes paiements</a>
      @else<a class="btn btn-ghost" href="{{ route('etudiant.bibliotheque', $x->resource_id ? ['livre' => $x->resource_id] : []) }}" wire:navigate>Retour à la bibliothèque</a>@endif
    </div>
  </div></section>
</div>
