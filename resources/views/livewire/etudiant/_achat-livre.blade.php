{{-- Achat du livre affiché ($fiche) ; $a : achat déjà déclaré, le cas échéant. --}}
@if ($a?->status === 'en_attente')
  <div class="alert-strip as-warn mt-3" role="status"><i class="fa-solid fa-hourglass-half"></i><span><b>Paiement en cours de vérification</b><br>{{ fcfa($a->amount) }} par {{ $a->method }}{{ $a->transaction_ref ? ' · réf. '.$a->transaction_ref : '' }}. Vous serez prévenu dès que le livre est disponible.</span></div>
@else
  @if ($a?->status === 'refuse')<div class="alert-strip as-bad mt-3" role="alert"><i class="fa-solid fa-circle-exclamation"></i><span><b>Paiement non confirmé.</b> {{ $a->reason }}</span></div>@endif
  @if (! $achat || $enLigne)
    @if ($enLigne)
      @error('xpaye')<p class="small text-danger mt-3 mb-0" role="alert">{{ $message }}</p>@enderror
      @error('achat')<p class="small text-danger mt-3 mb-0" role="alert">{{ $message }}</p>@enderror
      @if ($total > $fiche->price)
      <div class="lib-dl mt-3">
        <div class="lib-dl-row"><span>Prix du livre</span><b>{{ fcfa($fiche->price) }}</b></div>
        <div class="lib-dl-row"><span>Frais de paiement en ligne</span><b>{{ fcfa($total - $fiche->price) }}</b></div>
        <div class="lib-dl-row"><span>Total à payer</span><b>{{ fcfa($total) }}</b></div>
      </div>
      @endif
      <div class="bf-act"><button type="button" class="btn btn-primary btn-lg" wire:click="payerEnLigne" wire:loading.attr="disabled" wire:target="payerEnLigne"><i class="fa-solid fa-lock"></i>Payer en ligne · {{ fcfa($total) }}</button></div>
      <p class="small muted mt-2 mb-0">Dès que le paiement est confirmé, le livre est ajouté à votre étagère et vous pouvez le télécharger.</p>
    @else
    <div class="bf-act"><button type="button" class="btn btn-primary btn-lg" wire:click="acheter"><i class="fa-solid fa-cart-shopping"></i>Acheter · {{ fcfa($fiche->price) }}</button></div>
    @endif
  @else
    <form class="achat-livre mt-3" wire:submit="envoyerAchat">
      <h4>Payer {{ fcfa($fiche->price) }}</h4>
      <ol class="small ps-3">
        <li>Payez par <b>Orange Money, MTN MoMo, Moov Money ou Wave</b>, ou en espèces à l’accueil, avec votre matricule <b class="mono">{{ $s->matricule }}</b> en motif. <a target="_blank" rel="noopener" href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Bonjour, je souhaite acheter le livre « '.$fiche->title.' » ('.$s->matricule.').') }}">Demander le numéro sur WhatsApp</a></li>
        <li>Indiquez votre paiement ci-dessous. L’EVC le vérifie, puis ouvre le téléchargement.</li>
      </ol>
      @error('achat')<p class="small text-danger" role="alert">{{ $message }}</p>@enderror
      <div class="row g-3">
        <div class="col-sm-6"><label class="form-label" for="al-moyen">Moyen de paiement</label><select id="al-moyen" class="form-select @error('moyen') is-invalid @enderror" wire:model.live="moyen"><option value="">Choisir…</option>@foreach (\App\Models\Payment::METHODS as $m)<option>{{ $m }}</option>@endforeach</select>@error('moyen')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="al-ref">Référence{{ $moyen === 'Espèces' ? ' (facultatif)' : '' }}</label><input id="al-ref" class="form-control @error('reference') is-invalid @enderror" wire:model="reference" maxlength="80" placeholder="Reçue par SMS">@error('reference')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-12"><label class="form-label" for="al-preuve">Capture du paiement (facultatif)</label><input id="al-preuve" type="file" class="form-control @error('preuve') is-invalid @enderror" wire:model="preuve" accept="image/jpeg,image/png,image/webp,application/pdf">@error('preuve')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="small muted mt-1" wire:loading wire:target="preuve">Envoi du fichier…</div></div>
      </div>
      <div class="bf-act"><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="envoyerAchat,preuve"><i class="fa-solid fa-paper-plane"></i>J’ai payé, envoyer</button></div>
    </form>
  @endif
@endif
