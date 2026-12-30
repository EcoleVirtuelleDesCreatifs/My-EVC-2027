@php($ouvert = in_array($x->status, \App\Models\OnlinePayment::OUVERTS, true))
@php([$icone, $ton, $titre, $texte] = match (true) {
    $x->status === 'reussi' && ! $x->livemode => ['fa-flask', 'warn', 'Paiement d’essai réussi', 'La liaison avec XPaye fonctionne. Aucun argent n’a été reçu et rien n’a été enregistré.'],
    $x->status === 'reussi' && $x->kind === 'livre' => ['fa-circle-check', 'ok', 'Merci, votre livre est disponible', 'Votre paiement est confirmé. Vous pouvez télécharger votre livre maintenant.'],
    $x->status === 'reussi' => ['fa-circle-check', 'ok', 'Merci, votre paiement est confirmé', 'Il est déduit de votre solde. Votre reçu est disponible.'],
    $x->status === 'a_verifier' => ['fa-circle-exclamation', 'warn', 'Paiement reçu, à vérifier', 'L’EVC est prévenue et vous répondra. Ne payez pas une seconde fois.'],
    $ouvert => ['fa-hourglass-half', 'lav', 'Confirmation en attente', 'Si vous venez de valider sur votre téléphone, patientez : cette page se met à jour toute seule. Ne payez pas une seconde fois.'],
    default => ['fa-circle-xmark', 'bad', 'Le paiement n’a pas abouti', 'Aucun versement n’a été enregistré. Vous pouvez réessayer.'],
})
<div class="pay-retour" @if ($ouvert) wire:poll.6s="verifier" @endif>
  <section class="panel"><div class="panel-b" role="status">
    <span class="pay-ico p-{{ $ton }}"><i class="fa-solid {{ $icone }}" aria-hidden="true"></i></span>
    <h2>{{ $titre }}</h2><p>{{ $texte }}</p>
    <div class="lib-dl text-start">
      <div class="lib-dl-row"><span>Objet</span><b>{{ $x->objet() }}</b></div>
      <div class="lib-dl-row"><span>Montant</span><b>{{ fcfa($x->amount) }}</b></div>
      @if ($x->method)<div class="lib-dl-row"><span>Moyen</span><b>{{ $x->moyen() }}</b></div>@endif
      <div class="lib-dl-row"><span>Référence</span><b class="mono">{{ $x->reference }}</b></div>
    </div>
    <div class="d-flex flex-wrap gap-2 justify-content-center mt-4">
      @if ($x->status === 'reussi' && $x->livemode && $x->kind === 'livre' && $x->resource)<a class="btn btn-primary" href="{{ route('etudiant.ressource', $x->resource) }}"><i class="fa-solid fa-download"></i>Télécharger mon livre</a>@endif
      @if ($x->payment)<a class="btn btn-primary" href="{{ route('pdf.recu', $x->payment) }}" target="_blank"><i class="fa-solid fa-file-pdf"></i>Mon reçu</a>@endif
      @if ($x->status === 'cree' && $x->expires_at?->isFuture())<a class="btn btn-primary" href="{{ $x->checkout_url }}">Reprendre le paiement</a>@endif
      <a class="btn btn-ghost" href="{{ $x->kind === 'livre' ? route('etudiant.bibliotheque', $x->resource_id ? ['livre' => $x->resource_id] : []) : route('etudiant.paiements') }}" wire:navigate>{{ $x->kind === 'livre' ? 'Retour à la bibliothèque' : 'Mes paiements' }}</a>
    </div>
  </div></section>
</div>
