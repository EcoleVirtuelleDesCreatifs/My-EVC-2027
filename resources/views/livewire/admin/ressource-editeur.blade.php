<div class="stack">
  <a href="{{ $back }}" wire:navigate class="btn btn-quiet align-self-start"><i class="fa-solid fa-arrow-left"></i>Retour à la bibliothèque</a>
  <form wire:submit="enregistrer" class="stack">
    <x-panel title="Présentation de la ressource" sub="Préparez les informations qui seront visibles dans la bibliothèque des étudiants.">
      <div class="row g-3">
        <div class="col-12"><label for="resource-title" class="form-label">Titre *</label><input id="resource-title" class="form-control" wire:model="r.title" maxlength="150" required>@error('r.title')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-md-6"><label for="resource-category" class="form-label">Rayon *</label><select id="resource-category" class="form-select" wire:model="r.category">@foreach (\App\Models\Resource::CATEGORIES as $key => $category)<option value="{{ $key }}">{{ $category[0] }}</option>@endforeach</select>@error('r.category')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-md-6"><label class="form-label">Formation(s) {{ $trainer ? '*' : '' }}</label>
          <div class="d-flex flex-wrap gap-3 border rounded-3 p-3">
            @foreach ($formations as $f)
              <label class="form-check d-flex align-items-center gap-2 mb-0"><input class="form-check-input mt-0" type="checkbox" wire:model="r.formation_ids" value="{{ $f->id }}"><x-fchip :code="$f->code" /> {{ $f->short_name }}</label>
            @endforeach
          </div>
          @error('r.formation_ids')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
          @unless ($trainer)<p class="small muted mt-1 mb-0">Aucune case cochée = ressource commune à toutes les formations.</p>@endunless
        </div>
        <div class="col-12"><span class="form-label d-block">Description *</span><x-texte-editor field="r.description" label="Description de la ressource" :max="5000" placeholder="Présentez l’ouvrage : sujet, sommaire, à qui il s’adresse, conseils d’utilisation…" wire:key="tx-ressource-{{ $editId ?? 'new' }}" /></div>
      </div>
    </x-panel>
    <x-panel title="Image de couverture" sub="Facultative : sans image, une couverture illustrée est créée avec le titre.">
      <div class="res-cover" x-data="{ envoi: false }" x-on:livewire-upload-start="envoi = true" x-on:livewire-upload-finish="envoi = false" x-on:livewire-upload-error="envoi = false">
        @php($apercu = $couverture && $couverture->isPreviewable() ? $couverture->temporaryUrl() : ($retirerCouverture ? null : $existing?->cover_image))
        <div class="res-cover-vue">@if ($apercu)<img src="{{ $apercu }}" alt="Aperçu de la couverture">@else<span><i class="fa-solid fa-image" aria-hidden="true"></i>Aucune image</span>@endif</div>
        <div class="res-cover-txt">
          <label for="resource-cover" class="form-label">{{ $apercu ? 'Remplacer l’image' : 'Choisir une image' }}</label>
          <input id="resource-cover" type="file" class="form-control @error('couverture') is-invalid @enderror" wire:model="couverture" accept="image/jpeg,image/png,image/webp">
          @error('couverture')<div class="invalid-feedback">{{ $message }}</div>@enderror
          <p class="small muted mt-2 mb-0">Format portrait conseillé : 720 × 1080 pixels. JPG, PNG ou WebP, 5 Mo maximum.</p>
          <p class="small mt-2 mb-0" x-show="envoi" x-cloak role="status"><i class="fa-solid fa-spinner fa-spin me-1"></i>Envoi de l’image…</p>
          @if ($apercu)<button type="button" class="btn btn-quiet btn-sm mt-2" wire:click="enleverCouverture"><i class="fa-solid fa-trash-can"></i>Retirer l’image</button>@endif
        </div>
      </div>
    </x-panel>
    @if ($vente)
    <x-panel title="Prix">
      <div class="d-flex flex-wrap gap-3">
        <label class="form-check"><input class="form-check-input" type="radio" name="prix" wire:model.live.boolean="r.paid" value="0" @checked(! ($r['paid'] ?? false))> Gratuit pour les étudiants</label>
        <label class="form-check"><input class="form-check-input" type="radio" name="prix" wire:model.live.boolean="r.paid" value="1" @checked($r['paid'] ?? false)> Payant</label>
      </div>
      @if ($r['paid'] ?? false)
        <div class="d-flex flex-wrap gap-3 mt-3">
          <label class="form-check"><input class="form-check-input" type="checkbox" wire:model.live="r.numerique"> Version numérique</label>
          <label class="form-check"><input class="form-check-input" type="checkbox" wire:model.live="r.paper"> Livre imprimé</label>
        </div>
        @error('r.numerique')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
        @if ($r['numerique'] ?? true)
        @php($prix = is_numeric($r['price'] ?? null) && $r['price'] > 0 && $r['price'] <= 1000000 ? (int) $r['price'] : 0)
        @php($totalPaye = \App\Services\OnlinePaymentService::total($prix))
        <div class="prix-calc mt-3">
          <div><label class="form-label" for="resource-price">Prix étudiant *</label>
            <div class="input-group"><input id="resource-price" class="form-control @error('r.price') is-invalid @enderror" type="number" inputmode="numeric" min="100" max="1000000" step="1" wire:model.live.debounce.250ms="r.price" placeholder="5000"><span class="input-group-text">FCFA</span></div></div>
          <span class="prix-signe" aria-hidden="true">+</span>
          <div><span class="form-label d-block">Frais XPaye ({{ str_replace('.', ',', (string) \App\Services\OnlinePaymentService::taux()) }} %)</span><output class="prix-val" for="resource-price">{{ $prix ? number_format($totalPaye - $prix, 0, ',', ' ').' FCFA' : '—' }}</output></div>
          <span class="prix-signe" aria-hidden="true">=</span>
          <div><span class="form-label d-block">Total payé par l’étudiant</span><output class="prix-val is-total" for="resource-price" aria-live="polite">{{ $prix ? number_format($totalPaye, 0, ',', ' ').' FCFA' : '—' }}</output></div>
        </div>
        @error('r.price')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
        <p class="small muted mt-2 mb-0">Indiquez le montant que vous voulez recevoir. En ligne, l’étudiant paie le total affiché, sans pouvoir le modifier. Dès que le paiement est confirmé, le livre s’ouvre dans son espace et il peut le télécharger.</p>
        <p class="small mt-2 mb-0" aria-live="polite">Prix public (vitrine et liens partagés), {{ \App\Models\Resource::COEF_PUBLIC }} fois le prix étudiant : <b>{{ $prix ? number_format($prix * \App\Models\Resource::COEF_PUBLIC, 0, ',', ' ').' FCFA' : '—' }}</b></p>
        @endif
        @if ($r['paper'] ?? false)
        @php($imp = is_numeric($r['paper_price'] ?? null) && $r['paper_price'] > 0 && $r['paper_price'] <= 500000 ? (int) $r['paper_price'] : 0)
        <h3 class="fs-6 mt-4">Livre imprimé</h3>
        <div class="row g-3">
          <div class="col-sm-6 col-lg-4"><label class="form-label" for="resource-paper">Prix étudiant du livre imprimé *</label>
            <div class="input-group"><input id="resource-paper" class="form-control" type="number" inputmode="numeric" min="100" max="500000" wire:model.live.debounce.250ms="r.paper_price"><span class="input-group-text">FCFA</span></div>@error('r.paper_price')<div class="small text-danger mt-1">{{ $message }}</div>@enderror</div>
          <div class="col-sm-6 col-lg-4"><label class="form-label" for="resource-stock">Exemplaires en stock</label>
            <input id="resource-stock" class="form-control" type="number" inputmode="numeric" min="0" wire:model="r.stock" placeholder="Vide = sans limite">@error('r.stock')<div class="small text-danger mt-1">{{ $message }}</div>@enderror</div>
        </div>
        <p class="small mt-2 mb-0" aria-live="polite">Prix public, {{ \App\Models\Resource::COEF_PUBLIC }} fois le prix étudiant : <b>{{ $imp ? number_format($imp * \App\Models\Resource::COEF_PUBLIC, 0, ',', ' ').' FCFA' : '—' }}</b></p>
        <p class="small muted mt-2 mb-0">Les frais de livraison s’ajoutent selon la zone choisie par l’acheteur, sans être doublés. @can('admin.finances')<a href="{{ route('admin.livraisons') }}#zones" target="_blank" rel="noopener">Gérer les zones de livraison</a>@endcan</p>
        @endif
        <label class="form-check mt-3"><input class="form-check-input" type="checkbox" wire:model="r.public_sale"> Vente ouverte à tous : les étudiants peuvent partager un lien d’achat, et leurs contacts paient sans compte</label>
        @if ($existing?->partageable())<p class="small mt-2 mb-0"><a href="{{ $existing->lienPublic() }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Voir la page de vente</a></p>@endif
      @endif
    </x-panel>
    @endif
    @if ($vente && ($r['paid'] ?? false))
    <x-panel title="Référencement Google" sub="Ce que les moteurs de recherche affichent pour la page de vente. Sans saisie, le titre et le début de la description sont repris.">
      <div class="row g-3">
        <div class="col-md-8"><label class="form-label" for="resource-author">Auteur</label><input id="resource-author" class="form-control" wire:model="r.author" maxlength="120" placeholder="Bilé Bossombra">@error('r.author')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="resource-pages">Nombre de pages</label><input id="resource-pages" class="form-control" type="number" min="1" max="5000" wire:model="r.pages">@error('r.pages')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-12"><label class="form-label" for="resource-seo">Titre pour Google</label><input id="resource-seo" class="form-control" wire:model="r.seo_title" maxlength="60" placeholder="Sujet recherché + nom du livre, 54 caractères conseillés">@error('r.seo_title')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-12"><label class="form-label" for="resource-seo-d">Description pour Google</label><textarea id="resource-seo-d" class="form-control" rows="2" wire:model="r.seo_description" maxlength="160" placeholder="Ce que le lecteur va apprendre, en 160 caractères au plus"></textarea>@error('r.seo_description')<div class="small text-danger">{{ $message }}</div>@enderror</div>
      </div>
    </x-panel>
    @endif
    <x-panel title="Fichier ou lien" sub="Les fichiers hébergés restent privés et sont téléchargés depuis un compte habilité.">
      <div class="row g-3">
        <div class="col-12 d-flex flex-wrap gap-3">
          <label class="form-check"><input class="form-check-input" type="radio" wire:model.live="r.source" value="fichier"> Fichier hébergé par l’EVC</label>
          <label class="form-check"><input class="form-check-input" type="radio" wire:model.live="r.source" value="lien"> Lien vers le site officiel</label>
        </div>
        @if (($r['source'] ?? 'fichier') === 'fichier')
          <div class="col-12" x-data="{ uploading: false, progress: 0, error: false }" x-on:livewire-upload-start="uploading = true; progress = 0; error = false" x-on:livewire-upload-finish="uploading = false" x-on:livewire-upload-error="uploading = false; error = true" x-on:livewire-upload-progress="progress = $event.detail.progress">
            <label for="resource-file" class="form-label">{{ $existing?->path ? 'Remplacer le fichier (facultatif)' : 'Fichier à télécharger'.(($r['paid'] ?? false) && ($r['paper'] ?? false) && ! ($r['numerique'] ?? true) ? ' (facultatif : livre imprimé seulement)' : ' *') }}</label>
            <input id="resource-file" type="file" wire:model="fichier" class="form-control @error('fichier') is-invalid @enderror">
            @error('fichier')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <p class="small muted mt-2 mb-0">Limite de la bibliothèque : 50 Mo. Limite actuelle du serveur : {{ number_format($uploadLimit / 1048576, 0, ',', ' ') }} Mo.</p>
            @if ($existing?->path)<p class="small muted mt-2">Un fichier est déjà associé à cette ressource. Laissez ce champ vide pour le conserver.</p>@endif
            <div x-show="uploading" x-cloak class="mt-2"><progress max="100" :value="progress" class="w-100"></progress><span class="small" x-text="'Envoi du fichier : ' + progress + ' %'"></span></div>
            <p x-show="error" x-cloak role="alert" class="small text-danger mt-2">L’envoi a échoué. Vérifiez la taille du fichier et votre connexion, puis réessayez.</p>
            @if ($fichier)<p class="small mt-2 mb-0"><i class="fa-solid fa-paperclip me-1"></i>{{ $fichier->getClientOriginalName() }} — prêt à enregistrer.</p>@endif
          </div>
        @else
          <div class="col-12"><label for="resource-url" class="form-label">Adresse du site officiel *</label><input id="resource-url" type="url" class="form-control" wire:model="r.url" placeholder="https://" required>@error('r.url')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        @endif
        <div class="col-md-4"><label for="resource-format" class="form-label">Format</label><input id="resource-format" class="form-control" wire:model="r.format" maxlength="60" placeholder="PDF, ZIP, PSD, vidéo…">@error('r.format')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label for="resource-size" class="form-label">Taille</label><input id="resource-size" class="form-control" wire:model="r.size" maxlength="30" placeholder="Renseignée lors de l’envoi">@error('r.size')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label for="resource-licence" class="form-label">Licence *</label><select id="resource-licence" class="form-select" wire:model="r.licence">@foreach (\App\Models\Resource::LICENCES as $licence)<option>{{ $licence }}</option>@endforeach</select>@error('r.licence')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-12"><label for="resource-compatible" class="form-label">Compatibilité et outils nécessaires</label><input id="resource-compatible" class="form-control" wire:model="r.compatible" maxlength="120" placeholder="Windows, macOS, mobile, Photoshop, Illustrator…">@error('r.compatible')<div class="small text-danger">{{ $message }}</div>@enderror</div>
      </div>
    </x-panel>
    <x-panel title="Publication et visibilité">
      <div class="stack gap-3">
        <label class="form-check"><input class="form-check-input" type="checkbox" wire:model="r.essential"> Indispensable : mettre en avant dans « Pour bien démarrer »</label>
        <label class="form-check"><input class="form-check-input" type="checkbox" wire:model="r.published"> Publier maintenant — sinon enregistrer en brouillon</label>
        @unless ($editId)<label class="form-check"><input class="form-check-input" type="checkbox" wire:model="notifier"> Prévenir les étudiants concernés par une notification</label>@endunless
      </div>
    </x-panel>
    <div class="d-flex gap-2 justify-content-end mb-4"><a href="{{ $back }}" wire:navigate class="btn btn-ghost">Annuler</a><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="enregistrer,fichier,couverture"><i class="fa-solid fa-floppy-disk"></i><span wire:loading.remove wire:target="enregistrer">Enregistrer la ressource</span><span wire:loading wire:target="enregistrer">Enregistrement…</span></button></div>
  </form>
</div>
