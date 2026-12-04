<div>
  <form wire:submit="inviter" class="u-grid u-1-1 align-items-start">
    <div class="d-flex flex-column gap-3">
      <x-panel title="Identité">
        <p class="small muted mt-0">Seul le minimum est demandé : l'étudiant complètera son dossier (coordonnées, photo, pièces) depuis son espace MY EVC après activation.</p>
        <div class="row g-3">
          <div class="col-sm-6"><label class="form-label" for="iv-pre">Prénoms *</label><input class="form-control @error('prenoms') is-invalid @enderror" id="iv-pre" wire:model="prenoms" autocomplete="off">@error('prenoms')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-sm-6"><label class="form-label" for="iv-nom">Nom *</label><input class="form-control @error('nom') is-invalid @enderror" id="iv-nom" wire:model="nom" autocomplete="off">@error('nom')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-sm-6"><label class="form-label" for="iv-mail">E-mail *</label><input class="form-control @error('email') is-invalid @enderror" type="email" id="iv-mail" wire:model="email" autocomplete="off">@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-sm-6"><label class="form-label" for="iv-tel">Téléphone</label><input class="form-control @error('telephone') is-invalid @enderror" id="iv-tel" wire:model="telephone" placeholder="Facultatif" autocomplete="off">@error('telephone')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        </div>
      </x-panel>

      <x-panel title="Inscription">
        <div class="row g-3">
          <div class="col-sm-6"><label class="form-label" for="iv-sess">Session *</label><select class="form-select @error('sessionId') is-invalid @enderror" id="iv-sess" wire:model="sessionId"><option value="">Choisir…</option>@foreach ($promotions as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>@error('sessionId')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-sm-6"><label class="form-label" for="iv-mode">Modalité *</label><select class="form-select" id="iv-mode" wire:model="mode"><option>En ligne</option><option>Présentiel</option></select></div>
        </div>
        <label class="form-label mt-3 mb-2">Formations *</label>
        @error('choisies')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
        <div class="d-flex flex-column gap-2">
          @foreach ($formations as $f)
            <div class="d-flex align-items-center gap-3 flex-wrap">
              <label class="form-check d-flex align-items-center gap-2 mb-0">
                <input class="form-check-input" type="checkbox" wire:model.live="choisies.{{ $f->id }}">
                <span><x-fchip :code="$f->code" /> <b>{{ $f->name }}</b></span>
              </label>
              @if ($choisies[$f->id] ?? false)
                <span class="small muted">catalogue {{ fcfa($f->price) }}</span>
                @if ($finances)
                  <span class="d-flex align-items-center gap-1 ms-auto"><label class="small mb-0 text-nowrap" for="iv-prix-{{ $f->id }}">Tarif convenu</label>
                    <input class="form-control form-control-sm @error('prix.'.$f->id) is-invalid @enderror" style="width:130px" type="number" min="0" id="iv-prix-{{ $f->id }}" wire:model.live="prix.{{ $f->id }}"></span>
                  @if (($prix[$f->id] ?? $f->price) < $f->price)<x-pill tone="ok">remise {{ fcfa($f->price - (int) $prix[$f->id]) }}</x-pill>@endif
                @endif
              @endif
            </div>
          @endforeach
          @if ($finances)
            <div class="d-flex align-items-center gap-3 flex-wrap">
              <label class="form-check d-flex align-items-center gap-2 mb-0">
                <input class="form-check-input" type="checkbox" wire:model.live="customOn">
                <span><x-fchip code="PERSO" /> <b>Autre formation (personnalisée)</b></span>
              </label>
            </div>
            @if ($customOn)
              <div class="row g-2 align-items-start ms-4">
                <div class="col-sm-7"><input class="form-control form-control-sm @error('customNom') is-invalid @enderror" wire:model.live="customNom" placeholder="Nom de la formation, ex. : Bureautique avancée" maxlength="80">@error('customNom')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-sm-5"><input class="form-control form-control-sm @error('customPrix') is-invalid @enderror" type="number" min="500" step="500" wire:model.live="customPrix" placeholder="Prix convenu (FCFA)">@error('customPrix')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
              </div>
              <p class="small muted ms-4 mt-1 mb-0">Une seule échéance « Solde » du prix convenu est créée — la formation n'apparaît pas dans le catalogue public.</p>
            @endif
          @endif
        </div>
        @if ($finances)<p class="small muted mt-3 mb-0">Le « tarif convenu » inférieur au catalogue est enregistré comme remise traçable sur la fiche étudiant. Total convenu : <b>{{ fcfa($total) }}</b>.</p>@endif
      </x-panel>
    </div>

    <div class="d-flex flex-column gap-3">
      @if ($finances)
        <x-panel title="Déjà réglé (ancienne plateforme)">
          <div class="chips-in mb-3">
            @foreach (['aucun' => 'Rien', 'versement' => 'Versement + reçu', 'reduction' => 'Réduction du reste dû'] as $k => $l)
              <label class="cin"><input type="radio" wire:model.live="ajustement" value="{{ $k }}"><span>{{ $l }}</span></label>
            @endforeach
          </div>
          @if ($ajustement !== 'aucun')
            <div class="row g-3">
              <div class="col-12"><label class="form-label" for="iv-am">Montant déjà réglé (FCFA) *</label><input class="form-control @error('ajustMontant') is-invalid @enderror" type="number" id="iv-am" wire:model="ajustMontant" min="500">@error('ajustMontant')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
              @if ($ajustement === 'versement')
                <div class="col-sm-6"><label class="form-label" for="iv-me">Moyen de paiement *</label><select class="form-select" id="iv-me" wire:model="ajustMethode">@foreach (\App\Models\Payment::METHODS as $me)<option>{{ $me }}</option>@endforeach</select></div>
                <div class="col-sm-6"><label class="form-label" for="iv-da">Date du versement *</label><input class="form-control @error('ajustDate') is-invalid @enderror" type="date" id="iv-da" wire:model="ajustDate" max="{{ now()->toDateString() }}">@error('ajustDate')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
              @endif
              <div class="col-12"><label class="form-label" for="iv-no">Note</label><input class="form-control @error('ajustNote') is-invalid @enderror" id="iv-no" wire:model="ajustNote" placeholder="Ex. : réglé en mai 2025 sur l'ancien site" maxlength="120">@error('ajustNote')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            </div>
            <p class="small muted mt-3 mb-0">
              @if ($ajustement === 'versement') Un versement comptable est enregistré (caisse + reçu PDF), imputé sur l'échéancier.
              @else Le reste dû est réduit directement sur les échéances, sans mouvement de caisse — tracé comme remise.
              @endif
            </p>
          @endif
        </x-panel>
      @endif

      <x-panel title="Invitation">
        @if ($errors->any())
          <div class="alert alert-danger small"><b>Corrigez puis réessayez :</b><ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        <label class="form-check d-flex align-items-start gap-2">
          <input class="form-check-input mt-1" type="checkbox" wire:model="envoyer">
          <span>Envoyer l'e-mail d'activation<br><small class="muted">L'étudiant reçoit un lien (valable 7 jours) pour choisir son mot de passe et compléter son dossier.</small></span>
        </label>
        <div class="mt-3"><button class="btn btn-primary w-100" type="submit" wire:loading.attr="disabled"><i class="fa-solid fa-paper-plane"></i>Créer le compte{{ $envoyer ? ' et envoyer l’invitation' : '' }}</button><span class="small muted d-block text-center mt-2" wire:loading wire:target="inviter">Création en cours…</span></div>
      </x-panel>
    </div>
  </form>
</div>
