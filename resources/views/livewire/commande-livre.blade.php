@php($ouvert = in_array($x->status, \App\Models\OnlinePayment::OUVERTS, true))
@php($pret = $x->purchase?->status === 'valide')
@php([$icone, $ton, $titre, $texte] = match (true) {
    $pret && $x->purchase->papier() => ['fa-circle-check', 'ok', $x->purchase->delivery_status === 'a_preparer' ? 'Merci, votre commande est confirmée' : 'Votre commande : '.mb_strtolower($x->purchase->etatLivraison()), 'Gardez l’adresse de cette page, envoyée à '.$x->buyer_email.' : elle vous indique où en est votre commande.'],
    $pret => ['fa-circle-check', 'ok', 'Merci, votre livre est disponible', 'Votre paiement est confirmé. Le lien de cette page part aussi à '.$x->buyer_email.'.'],
    $x->status === 'a_verifier' => ['fa-circle-exclamation', 'warn', 'Paiement reçu, à vérifier', 'L’EVC est prévenue et vous répondra. Ne payez pas une seconde fois.'],
    $ouvert => ['fa-hourglass-half', 'lav', 'Confirmation en attente', 'Si vous venez de valider sur votre téléphone, patientez : cette page se met à jour toute seule. Ne payez pas une seconde fois.'],
    default => ['fa-circle-xmark', 'bad', 'Le paiement n’a pas abouti', 'Vous n’avez pas acheté ce livre. Vous pouvez réessayer.'],
})
<div class="pay-retour" @if ($ouvert) wire:poll.6s="verifier" @endif>
  <section class="panel"><div class="panel-b" role="status">
    <span class="pay-ico p-{{ $ton }}"><i class="fa-solid {{ $icone }}" aria-hidden="true"></i></span>
    <h2>{{ $titre }}</h2><p>{{ $texte }}</p>
    <div class="lib-dl text-start">
      <div class="lib-dl-row"><span>Livre</span><b>{{ $x->resource?->title ?? 'Livre retiré' }}{{ $x->quantity > 1 ? ' × '.$x->quantity : '' }}</b></div>
      <div class="lib-dl-row"><span>Format</span><b>{{ $x->support === 'papier' ? 'Imprimé' : 'Numérique' }}</b></div>
      @if ($pret && $x->purchase->papier())<div class="lib-dl-row"><span>État</span><b>{{ $x->purchase->etatLivraison() }}</b></div>@endif
      @if ($x->amount > $x->prix())<div class="lib-dl-row"><span>Prix du livre</span><b>{{ fcfa($x->prix() - $x->shipping) }}</b></div>
      @if ($x->shipping)<div class="lib-dl-row"><span>Livraison</span><b>{{ fcfa($x->shipping) }}</b></div>@endif
      <div class="lib-dl-row"><span>Frais de paiement en ligne</span><b>{{ fcfa($x->amount - $x->prix()) }}</b></div>@endif
      <div class="lib-dl-row"><span>Total</span><b>{{ fcfa($x->amount) }}</b></div>
      @if ($x->support === 'papier')@foreach (\App\Support\CommandePapier::lignes($x->delivery) as $k => $v)<div class="lib-dl-row"><span>{{ $k }}</span><b>{{ $v }}</b></div>@endforeach @endif
      @if ($x->method)<div class="lib-dl-row"><span>Moyen</span><b>{{ $x->moyen() }}</b></div>@endif
      <div class="lib-dl-row"><span>Référence</span><b class="mono">{{ $x->reference }}</b></div>
    </div>
    <div class="d-flex flex-wrap gap-2 justify-content-center mt-4">
      @if ($pret)
        @if (! $x->purchase->papier())<a class="btn btn-primary" href="{{ route('livre.telecharger', $x->buyer_token) }}"><i class="fa-solid fa-download"></i>Télécharger mon livre</a>@endif
        <a class="btn btn-ghost" href="{{ route('livre.recu', $x->buyer_token) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>Mon reçu</a>
      @elseif ($x->status === 'cree' && $x->checkout_url && $x->expires_at?->isFuture())
        <a class="btn btn-primary" href="{{ $x->checkout_url }}">Reprendre le paiement</a>
      @elseif (! $ouvert && $x->status !== 'a_verifier' && $x->resource?->partageable())
        <a class="btn btn-primary" href="{{ $x->resource->lienPublic() }}#acheter">Réessayer</a>
      @endif
    </div>
    @if ($x->status === 'a_verifier')<p class="small mt-3 mb-0">Une question ? <a href="https://wa.me/{{ \App\Models\Setting::get('whatsapp_ci') }}?text={{ rawurlencode('Bonjour, ma commande de livre '.$x->reference.' est à vérifier.') }}" target="_blank" rel="noopener">Écrire à l’EVC sur WhatsApp</a></p>@endif
  </div></section>
</div>
