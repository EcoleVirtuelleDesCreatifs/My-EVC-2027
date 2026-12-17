@php($max = \App\Livewire\Admin\ActualiteEditeur::MAX_TEXTE)
<div>
  <a class="btn btn-quiet btn-sm mb-3" href="{{ route($retour) }}" wire:navigate><i class="fa-solid fa-arrow-left"></i>{{ $retour === 'admin.actualites' ? 'Retour aux actualités' : 'Retour aux entreprises RECO 60' }}</a>
  <form class="pe-layout" wire:key="article-{{ $etat }}" x-data="evcArticleEditor($wire, @js(['field' => 'n.body', 'subject' => 'Cet article', 'blankAlt' => true, 'hints' => (object) [], 'extensions' => [], 'maxMb' => 0, 'images' => \App\Models\ProjectFile::IMAGES, 'imageMaxMb' => \App\Models\ProjectFile::IMAGE_MAX_MB, 'tempImage' => \App\Support\ProjectBrief::TEMP_IMAGE, 'cover' => $coverOuverture, 'draft' => $etat === 'brouillon']))"
        @submit.prevent="publish()" @input="touch()" @change="touch()" @keydown.ctrl.s.prevent="draft ? keepDraft() : publish()" @keydown.meta.s.prevent="draft ? keepDraft() : publish()">
    <div class="pe-main">
      <x-panel class="pe-panel" title="Article">
        <x-slot:tools>
          <div class="pe-tabs" role="group" aria-label="Affichage">
            <button type="button" @click="editing = true" :aria-pressed="editing" aria-pressed="true"><i class="fa-solid fa-pen" aria-hidden="true"></i>Écrire</button>
            <button type="button" @click="preview()" :aria-pressed="!editing" aria-pressed="false"><i class="fa-solid fa-eye" aria-hidden="true"></i>Aperçu</button>
          </div>
        </x-slot:tools>
        <div class="project-editor pe-editor pe-article an-editor" wire:ignore :class="{ 'is-preview': !editing, 'is-drop': dropping }"
             @dragenter="dragOver($event)" @dragover="dragOver($event)" @dragleave="if (!$el.contains($event.relatedTarget)) dropping = false" @drop.prevent="drop($event)">
          <div class="pe-bar" x-show="editing">
            <div class="pe-tools" role="toolbar" aria-label="Mise en forme de l’article">
              <span class="pe-group">
                <button type="button" @mousedown.prevent @click="undo()" :disabled="!canUndo" title="Annuler (Ctrl+Z)" aria-label="Annuler la dernière modification"><i class="fa-solid fa-rotate-left"></i></button>
                <button type="button" @mousedown.prevent @click="redo()" :disabled="!canRedo" title="Rétablir (Ctrl+Y)" aria-label="Rétablir"><i class="fa-solid fa-rotate-right"></i></button>
              </span>
              <span class="pe-group">
                <button type="button" @mousedown.prevent @click="format('formatBlock', 'h2')" :aria-pressed="active.block === 'h2'" title="Titre de section">Titre</button>
                <button type="button" @mousedown.prevent @click="format('formatBlock', 'h3')" :aria-pressed="active.block === 'h3'" title="Sous-titre">Sous-titre</button>
                <button type="button" @mousedown.prevent @click="format('formatBlock', 'p')" :aria-pressed="active.block === 'p'" title="Texte courant">Texte</button>
              </span>
              <span class="pe-group">
                <button type="button" @mousedown.prevent @click="format('bold')" :aria-pressed="active.bold" title="Gras (Ctrl+B)" aria-label="Gras"><i class="fa-solid fa-bold"></i></button>
                <button type="button" @mousedown.prevent @click="format('italic')" :aria-pressed="active.italic" title="Italique (Ctrl+I)" aria-label="Italique"><i class="fa-solid fa-italic"></i></button>
                <button type="button" @mousedown.prevent @click="format('underline')" :aria-pressed="active.underline" title="Souligner (Ctrl+U)" aria-label="Souligner"><i class="fa-solid fa-underline"></i></button>
              </span>
              <span class="pe-group">
                <button type="button" @mousedown.prevent @click="format('insertUnorderedList')" :aria-pressed="active.ul" title="Liste à puces" aria-label="Liste à puces"><i class="fa-solid fa-list-ul"></i></button>
                <button type="button" @mousedown.prevent @click="format('insertOrderedList')" :aria-pressed="active.ol" title="Liste numérotée" aria-label="Liste numérotée"><i class="fa-solid fa-list-ol"></i></button>
                <button type="button" @mousedown.prevent @click="format('formatBlock', active.block === 'blockquote' ? 'p' : 'blockquote')" :aria-pressed="active.block === 'blockquote'" title="Citation" aria-label="Citation"><i class="fa-solid fa-quote-left"></i></button>
              </span>
              <span class="pe-group">
                <button type="button" @mousedown.prevent @click="openLink()" :aria-pressed="active.link" :aria-expanded="linking" title="Lien (Ctrl+K)" aria-label="Ajouter ou modifier un lien"><i class="fa-solid fa-link"></i></button>
                <button type="button" @mousedown.prevent @click="pickImage()" title="Insérer une image dans le texte" aria-label="Insérer une image"><i class="fa-solid fa-image"></i></button>
                <button type="button" @mousedown.prevent @click="addRule()" title="Ligne de séparation" aria-label="Insérer une ligne de séparation"><i class="fa-solid fa-minus"></i></button>
                <button type="button" @mousedown.prevent @click="clearFormat()" title="Effacer la mise en forme" aria-label="Effacer la mise en forme"><i class="fa-solid fa-eraser"></i></button>
              </span>
            </div>
            <div class="pe-pop" x-show="linking" x-cloak @keydown.escape.stop="closeLink()">
              <label class="visually-hidden" for="pe-link">Adresse du lien</label>
              <input id="pe-link" x-ref="link" class="form-control" type="text" inputmode="url" x-model="linkUrl" placeholder="https://… ou adresse e-mail" :aria-invalid="linkError !== ''" @input.stop @change.stop @keydown.enter.prevent="applyLink()">
              <button type="button" class="btn btn-primary btn-sm" @click="applyLink()">Appliquer</button>
              <button type="button" class="btn btn-ghost btn-sm" x-show="active.link" @click="removeLink()">Retirer le lien</button>
              <button type="button" class="btn btn-quiet btn-sm" @click="closeLink()">Fermer</button>
              <span class="small text-danger w-100" role="alert" x-show="linkError" x-text="linkError"></span>
            </div>
          </div>
          <div class="pe-canvas" x-ref="canvas">
            <label class="an-cover" :class="{ 'is-empty': !cover, 'is-drop': coverDrop }" x-show="editing || cover" for="article-cover"
                   @dragover.prevent.stop="coverDrop = true" @dragenter.prevent.stop @dragleave="coverDrop = false" @drop.prevent.stop="setCover($event.dataTransfer.files[0])" @click="if (!editing) $event.preventDefault()">
              <template x-if="cover"><img :src="cover" alt=""></template>
              <span class="an-cover-empty" x-show="!cover"><i class="fa-solid fa-image" aria-hidden="true"></i><b>Ajoutez une image de couverture</b><span class="small">Glissez-la ici ou cliquez. Format conseillé : 1920 × 840 pixels.</span></span>
              <span class="an-cover-change" x-show="cover && editing"><i class="fa-solid fa-camera" aria-hidden="true"></i><span x-text="coverBusy ? 'Envoi…' : 'Changer l’image'"></span></span>
            </label>
            <input type="file" id="article-cover" class="visually-hidden" accept="image/jpeg,image/png,image/webp" aria-label="Image de couverture" @input.stop @change.stop="setCover($event.target.files[0]); $event.target.value = ''">
            <p class="small text-danger" role="alert" x-show="coverError" x-text="coverError" x-cloak></p>

            <div class="an-meta" x-show="!editing" x-cloak><b x-text="$wire.n.category"></b><span x-text="$wire.n.label"></span><span x-text="minutes + ' min de lecture'"></span></div>
            <textarea id="article-title" class="pe-headline" rows="1" x-ref="title" wire:model="n.title" maxlength="180" placeholder="Titre" aria-label="Titre de l’article" :readonly="!editing" x-init="$nextTick(() => fitTitle())" @input="fitTitle()" @keydown.enter.prevent="$refs.lead.focus()"></textarea>
            <textarea class="an-lead" rows="1" x-ref="lead" wire:model="n.excerpt" maxlength="400" placeholder="Chapeau : résumez l’article en une ou deux phrases" aria-label="Chapeau" :readonly="!editing" x-init="$nextTick(() => grow($el))" @input="grow($el)" @keydown.enter.prevent="focusCell(body())"></textarea>
            <div class="project-sheet is-article"><div class="project-sheet-content project-brief">
              <div x-ref="body" class="project-editor-body project-brief" data-placeholder="Écrivez ici. Collez depuis Word ou Google Docs, glissez vos images…" contenteditable="true" :contenteditable="editing" role="textbox" tabindex="0" aria-label="Texte de l’article" aria-multiline="true" :aria-readonly="!editing"
                   @input="typed()" @beforeinput="beforeInput($event)" @paste="paste($event)" @keydown="keys($event)" @dragstart.prevent @click="if (!editing && $event.target.closest('a')) $event.preventDefault(); pick($event)"></div>
            </div></div>
            <div class="an-picture" x-show="picture && editing" x-cloak :style="`top:${pictureTop}px`" role="group" aria-label="Image sélectionnée">
              <label class="small" for="article-alt">Description de l’image</label>
              <input id="article-alt" x-ref="alt" class="form-control" maxlength="180" x-model="alt" placeholder="Ex. : remise des certificats de la promo 2026" @input.stop @change.stop @keydown.enter.prevent="describe()">
              <div class="d-flex gap-2"><button type="button" class="btn btn-primary btn-sm" @click="describe()">Valider</button><button type="button" class="btn btn-ghost btn-sm" @click="removePicture()">Supprimer l’image</button></div>
            </div>
            <div class="pe-drop" x-show="dropping" x-cloak><span><i class="fa-solid fa-image"></i>Déposez l’image à l’endroit voulu dans le texte</span></div>
          </div>
        </div>
        <input type="file" class="d-none" x-ref="imagePicker" multiple accept="image/jpeg,image/png,image/webp,image/gif" aria-label="Choisir des images" @input.stop @change.stop="addImages($event.target.files); $event.target.value = ''">
        <template x-for="(message, i) in [...refused, ...refusedImages]" :key="i"><p class="small text-danger mt-2 mb-0" role="alert" x-text="message"></p></template>
        @foreach (collect(['couverture', 'n.title', 'n.excerpt', 'n.body', 'images', 'images.*'])->flatMap(fn ($c) => collect($errors->get($c))->flatten())->unique() as $message)<p class="small text-danger mt-2 mb-0" role="alert" data-error>{{ $message }}</p>@endforeach
        <div class="pe-foot small muted">
          <p class="mb-0" role="status" x-text="status"></p>
          <span class="pe-count"><span x-text="words.toLocaleString('fr-FR')">0</span> mots · <span x-text="minutes">1</span> min de lecture<span x-show="count > {{ $max - 5000 }}" x-cloak :class="{ 'text-danger': count > {{ $max }} }"> · <span x-text="count.toLocaleString('fr-FR')"></span> / {{ number_format($max, 0, ',', ' ') }} caractères</span></span>
        </div>
      </x-panel>
    </div>

    <aside class="pe-side" aria-label="Réglages de l’article">
      <x-panel title="Publication">
        <div class="pe-fields">
          <div class="d-flex align-items-center flex-wrap gap-2">
            @if ($etat === 'publie')<x-pill tone="ok">En ligne</x-pill><a class="small" href="{{ route('site.actualite', $article) }}" target="_blank" rel="noopener">Voir sur le site</a>
            @elseif ($etat === 'programme')<x-pill tone="info">Programmé</x-pill>
            @else<x-pill tone="warn">Brouillon</x-pill><span class="small muted">invisible sur le site</span>@endif
          </div>
          <ul class="an-checks" aria-label="Avant de publier">
            <template x-for="c in checks" :key="c.text"><li :class="{ 'is-ok': c.ok && !c.warn, 'is-warn': c.warn || !c.need }"><i class="fa-solid" :class="c.warn || (!c.ok && !c.need) ? 'fa-triangle-exclamation' : (c.ok ? 'fa-circle-check' : 'fa-circle')" aria-hidden="true"></i><span x-text="c.text"></span></li></template>
          </ul>
          <div><label class="form-label" for="article-category">Catégorie</label><input id="article-category" class="form-control @error('n.category') is-invalid @enderror" wire:model="n.category" list="article-categories" maxlength="60"><datalist id="article-categories">@foreach ($categories as $c)<option value="{{ $c }}">@endforeach</datalist>@error('n.category')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div><label class="form-label" for="article-label">Étiquette <span class="small muted">(facultatif)</span></label><input id="article-label" class="form-control" wire:model="n.label" maxlength="60" placeholder="Promo 2026"></div>
          @if ($entreprises->isNotEmpty())<div><label class="form-label" for="article-company">Entreprise RECO 60 présentée <span class="small muted">(facultatif)</span></label><select id="article-company" class="form-select @error('n.entreprise') is-invalid @enderror" wire:model="n.entreprise"><option value="">Aucune</option>@foreach ($entreprises as $co)<option value="{{ $co->id }}">{{ $co->name }}</option>@endforeach</select></div>@endif
          <div><label class="form-label" for="article-date">Date de publication</label><input id="article-date" class="form-control @error('n.date') is-invalid @enderror" type="datetime-local" wire:model="n.date">@error('n.date')<div class="invalid-feedback">{{ $message }}</div>@enderror<p class="small muted mt-1 mb-0" x-text="late ? 'L’article paraîtra tout seul à cette date.' : 'Vide : publication immédiate. Date à venir : programmée.'"></p></div>
          <label class="pe-publish" for="article-featured"><span class="form-check form-switch m-0 p-0"><input class="form-check-input m-0" type="checkbox" role="switch" id="article-featured" wire:model="n.featured"></span><span><b>À la une</b><span class="small muted d-block">Remplace l’article mis en avant.</span></span></label>
          <label class="pe-publish" for="article-newsletter"><span class="form-check form-switch m-0 p-0"><input class="form-check-input m-0" type="checkbox" role="switch" id="article-newsletter" wire:model="n.newsletter"></span>
            <span><b>Envoyer aux abonnés</b><span class="small muted d-block"><span x-show="!late">{{ $abonnes }} abonné{{ $abonnes > 1 ? 's' : '' }} recevr{{ $abonnes > 1 ? 'ont' : 'a' }} un e-mail dès la publication.</span><span x-show="late" x-cloak>Aucun e-mail ne part pour un article programmé.</span>@if ($article->newsletter_sent_at) Déjà envoyé le {{ $article->newsletter_sent_at->translatedFormat('j M Y à H:i') }}.@endif</span></span></label>
          <div class="pe-actions">
            <button class="btn btn-primary" type="submit" :disabled="saving || pending > 0 || coverBusy"><i class="fa-solid fa-paper-plane"></i><span x-text="late ? 'Programmer' : (draft ? 'Publier' : 'Mettre à jour')">{{ $etat === 'brouillon' ? 'Publier' : 'Mettre à jour' }}</span></button>
            @if ($etat === 'brouillon')<button class="btn btn-ghost" type="button" @click="keepDraft()" :disabled="saving || autosaving">Enregistrer le brouillon</button>
            @else<button class="btn btn-ghost" type="button" @click="unpublish()" :disabled="saving">Repasser en brouillon</button>@endif
          </div>
        </div>
      </x-panel>
      <x-panel title="Aperçu du partage" sub="WhatsApp, Facebook, LinkedIn">
        <div class="an-share" wire:ignore>
          <div class="an-share-img"><template x-if="cover"><img :src="cover" alt=""></template></div>
          <div class="an-share-txt"><small>ecolevirtuelledescreatifs.com</small><b x-text="$wire.n.title || 'Titre de l’article'"></b><span x-text="$wire.n.excerpt || 'Le chapeau apparaît ici.'"></span></div>
        </div>
      </x-panel>
    </aside>
  </form>
</div>
