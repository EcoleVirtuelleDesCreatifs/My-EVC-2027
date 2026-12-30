{{-- Commande du livre imprimé ($fiche) ; $zones vide = épuisé ou aucune zone ouverte. --}}
<section class="achat-papier" wire:key="papier-{{ $fiche->id }}">
  <h4 class="bf-format"><i class="fa-solid fa-book"></i>Livre imprimé</h4>
  @if (! $enLigne)
    <p class="small muted mb-0">La commande du livre imprimé n’est pas disponible pour le moment.</p>
  @elseif ($zones->isEmpty())
    <p class="small muted mb-0">Le livre imprimé est épuisé pour le moment.</p>
  @elseif (! $papier)
    <p class="small muted mb-2">Livré à votre adresse ou à retirer sur place.</p>
    <button type="button" class="btn btn-primary" wire:click="commanderPapier"><i class="fa-solid fa-truck"></i>Commander · {{ fcfa($fiche->paper_price) }}</button>
  @else
    @php($z = $zones->firstWhere('id', (int) ($commande['zone'] ?? 0)))
    @php($n = max(1, min($fiche->maxExemplaires(), (int) ($commande['quantite'] ?? 1))))
    @php($livres = $fiche->prix('papier') * $n)
    @php($aPayer = $z ? \App\Services\OnlinePaymentService::total($livres + $z->fee) : null)
    <form wire:submit="payerPapier">
      <div class="row g-3">
        <div class="col-sm-4"><label class="form-label" for="ap-q">Exemplaires</label><select id="ap-q" class="form-select" wire:model.live="commande.quantite">@foreach (range(1, $fiche->maxExemplaires()) as $i)<option value="{{ $i }}">{{ $i }}</option>@endforeach</select>@error('quantite')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-sm-8"><label class="form-label" for="ap-z">Livraison ou retrait</label><select id="ap-z" class="form-select" wire:model.live="commande.zone"><option value="">Choisir…</option>@foreach ($zones as $o)<option value="{{ $o->id }}">{{ $o->libelle() }}</option>@endforeach</select>@error('zone')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="ap-t">Téléphone</label><input id="ap-t" type="tel" class="form-control" wire:model="commande.telephone" maxlength="30">@error('telephone')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        @if (! $z?->pickup)
        @if ($z?->abroad)<div class="col-12"><label class="form-label" for="ap-pays">Pays</label><input id="ap-pays" class="form-control" wire:model="commande.pays" maxlength="80" autocomplete="country-name">@error('pays')<div class="small text-danger">{{ $message }}</div>@enderror</div>@endif
        <div class="col-sm-6"><label class="form-label" for="ap-v">Ville ou commune</label><input id="ap-v" class="form-control" wire:model="commande.ville" maxlength="100">@error('ville')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-12"><label class="form-label" for="ap-a">Adresse de livraison</label><input id="ap-a" class="form-control" wire:model="commande.adresse" maxlength="250" placeholder="Quartier, rue, repère">@error('adresse')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        @endif
        <div class="col-12"><label class="form-label" for="ap-p">Précisions (facultatif)</label><input id="ap-p" class="form-control" wire:model="commande.precision" maxlength="300"></div>
      </div>
      @if ($z)
      <div class="lib-dl mt-3">
        <div class="lib-dl-row"><span>Livre{{ $n > 1 ? 's' : '' }}</span><b>{{ fcfa($livres) }}</b></div>
        <div class="lib-dl-row"><span>{{ $z->pickup ? 'Retrait' : 'Livraison' }}</span><b>{{ $z->fee ? fcfa($z->fee) : 'Gratuit' }}</b></div>
        @if ($aPayer > $livres + $z->fee)<div class="lib-dl-row"><span>Frais de paiement en ligne</span><b>{{ fcfa($aPayer - $livres - $z->fee) }}</b></div>@endif
        <div class="lib-dl-row"><span>Total à payer</span><b>{{ fcfa($aPayer) }}</b></div>
      </div>
      @endif
      @error('xpaye')<p class="small text-danger mt-2 mb-0" role="alert">{{ $message }}</p>@enderror
      <div class="bf-act"><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="payerPapier"><i class="fa-solid fa-lock"></i>Payer{{ $aPayer ? ' '.fcfa($aPayer) : '' }}</button></div>
    </form>
  @endif
</section>
