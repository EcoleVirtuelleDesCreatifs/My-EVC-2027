@php($article = ! str_contains($p['brief'], '<table'))
@php($restants = \App\Models\ProjectFile::MAX_FILES - count($fichiers) - $joints->whereNotIn('id', $aRetirer)->count())
<div>
  <a class="btn btn-quiet btn-sm mb-3" href="{{ route('admin.projets', ['onglet' => 'catalogue']) }}" wire:navigate><i class="fa-solid fa-arrow-left"></i>Retour au catalogue</a>
  @if ($assigned)
    <div class="alert-strip as-warn mb-3">Ce projet est déjà attribué à {{ $assigned }} étudiant(s). Les modifications des consignes et des fichiers seront visibles sur leurs fiches. La formation ne peut plus être changée.</div>
  @endif
  <form class="pe-layout" x-data="evcBriefEditor($wire, @js(['hints' => \App\Support\ProjectBrief::hints(), 'extensions' => \App\Models\ProjectFile::EXTENSIONS, 'maxMb' => \App\Models\ProjectFile::MAX_MB, 'images' => \App\Models\ProjectFile::IMAGES, 'imageMaxMb' => \App\Models\ProjectFile::IMAGE_MAX_MB, 'tempImage' => \App\Support\ProjectBrief::TEMP_IMAGE]))"
        @submit.prevent="save()" @input="dirty = true" @change="dirty = true" @keydown.ctrl.s.prevent="save()" @keydown.meta.s.prevent="save()">
    <div class="pe-main">
      @unless ($article)
      <x-panel>
        <label class="form-label" for="project-title">Titre du projet</label>
        <input id="project-title" class="form-control pe-title @error('p.title') is-invalid @enderror" wire:model="p.title" maxlength="150" required placeholder="DG-01 — Identité visuelle d’un restaurant" aria-describedby="project-title-help">
        @error('p.title')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <p id="project-title-help" class="small muted mt-2 mb-0">Commencez par le code (DG-01, CM-12…) : il s’affiche en badge sur la fiche et fixe l’ordre dans le catalogue.</p>
      </x-panel>
      @endunless

      <x-panel title="Éditeur de consignes" class="pe-panel">
        <x-slot:tools>
          <div class="pe-tabs" role="group" aria-label="Affichage">
            <button type="button" @click="editing = true" :aria-pressed="editing" aria-pressed="true"><i class="fa-solid fa-pen" aria-hidden="true"></i>Écrire</button>
            <button type="button" @click="preview()" :aria-pressed="!editing" aria-pressed="false"><i class="fa-solid fa-eye" aria-hidden="true"></i>Aperçu étudiant</button>
          </div>
        </x-slot:tools>
        <div class="project-editor pe-editor {{ $article ? 'pe-article' : '' }}" wire:ignore :class="{ 'is-preview': !editing, 'is-drop': dropping }"
             @dragenter="dragOver($event)" @dragover="dragOver($event)" @dragleave="if (!$el.contains($event.relatedTarget)) dropping = false" @drop.prevent="drop($event)">
          <div class="pe-bar" x-show="editing">
            <div class="pe-tools" role="toolbar" aria-label="Mise en forme des consignes">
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
                <button type="button" @mousedown.prevent @click="$refs.picker.click()" title="Joindre des fichiers" aria-label="Joindre des fichiers"><i class="fa-solid fa-paperclip"></i></button>
                <button type="button" @mousedown.prevent @click="clearFormat()" title="Effacer la mise en forme" aria-label="Effacer la mise en forme"><i class="fa-solid fa-eraser"></i></button>
              </span>
              @unless ($article)<button type="button" class="pe-add" @mousedown.prevent @click="toggleMenu()" :aria-expanded="menu" aria-controls="pe-rubriques"><i class="fa-solid fa-plus"></i>Rubrique</button>@endunless
            </div>
            <div class="pe-pop" x-show="linking" x-cloak @keydown.escape.stop="closeLink()">
              <label class="visually-hidden" for="pe-link">Adresse du lien</label>
              <input id="pe-link" x-ref="link" class="form-control" type="text" inputmode="url" x-model="linkUrl" placeholder="https://… ou adresse e-mail" :aria-invalid="linkError !== ''" @input.stop @change.stop @keydown.enter.prevent="applyLink()">
              <button type="button" class="btn btn-primary btn-sm" @click="applyLink()">Appliquer</button>
              <button type="button" class="btn btn-ghost btn-sm" x-show="active.link" @click="removeLink()">Retirer le lien</button>
              <button type="button" class="btn btn-quiet btn-sm" @click="closeLink()">Fermer</button>
              <span class="small text-danger w-100" role="alert" x-show="linkError" x-text="linkError"></span>
            </div>
            <div class="pe-pop pe-rubriques" id="pe-rubriques" x-show="menu" x-cloak @keydown.escape.stop="menu = false">
              <span class="small muted w-100" x-text="row ? 'Insérer après la rubrique sélectionnée' : 'Insérer à la fin de la fiche'"></span>
              <template x-for="label in available" :key="label"><button type="button" class="pe-chip" @mousedown.prevent @click="addRow(label)" x-text="label"></button></template>
              <button type="button" class="pe-chip is-custom" @mousedown.prevent @click="addRow('')"><i class="fa-solid fa-pen me-1"></i>Rubrique personnalisée</button>
            </div>
          </div>
          <div class="pe-canvas" x-ref="canvas">
            @if ($article)
              <textarea id="project-title" class="pe-headline" rows="1" x-show="editing" wire:model="p.title" maxlength="150" required placeholder="Titre du projet" aria-label="Titre du projet" x-ref="title" x-init="$nextTick(() => fitTitle())" @input="fitTitle()" @keydown.enter.prevent="focusCell(body())"></textarea>
            @endif
            <x-project-sheet :title="$p['title']" :type="$p['type']" :editor="true" :article="$article">
              <div x-ref="body" class="project-editor-body project-brief" data-placeholder="Rédigez les consignes ici : contexte, mission, livrables…" contenteditable="true" :contenteditable="editing" role="textbox" tabindex="0" aria-label="Consignes du projet" aria-multiline="true" :aria-readonly="!editing" aria-describedby="project-editor-help"
                   @input="typed()" @beforeinput="beforeInput($event)" @paste="paste($event)" @keydown="keys($event)" @dragstart.prevent @click="if (!editing && $event.target.closest('a')) $event.preventDefault()"></div>
              <p class="pe-blank" x-show="!editing && count === 0" x-cloak>Aucune consigne rédigée pour le moment.</p>
            </x-project-sheet>
            <div class="pe-row" x-show="editing && row" x-cloak :style="`top:${rowTop}px`" role="toolbar" aria-label="Rubrique sélectionnée">
              <button type="button" @mousedown.prevent @click="moveRow(-1)" title="Monter la rubrique" aria-label="Monter la rubrique"><i class="fa-solid fa-arrow-up"></i></button>
              <button type="button" @mousedown.prevent @click="moveRow(1)" title="Descendre la rubrique" aria-label="Descendre la rubrique"><i class="fa-solid fa-arrow-down"></i></button>
              <button type="button" @mousedown.prevent @click="removeRow()" title="Supprimer la rubrique (Ctrl+Z pour annuler)" aria-label="Supprimer la rubrique"><i class="fa-solid fa-trash"></i></button>
            </div>
            <div class="pe-drop" x-show="dropping" x-cloak><span><i class="fa-solid fa-paperclip"></i>Image : dans le texte · autre fichier : en pièce jointe</span></div>
          </div>
        </div>
        <input type="file" class="d-none" x-ref="imagePicker" multiple accept="image/jpeg,image/png,image/webp,image/gif" aria-label="Choisir des images" @change="addImages($event.target.files); $event.target.value = ''">
        <template x-for="(message, i) in refusedImages" :key="i"><p class="small text-danger mt-2 mb-0" role="alert" x-text="message"></p></template>
        @foreach ([...$errors->get('images'), ...collect($errors->get('images.*'))->flatten()] as $message)<p class="small text-danger mt-2 mb-0" role="alert" data-error>{{ $message }}</p>@endforeach
        @if ($article) @error('p.title')<div class="text-danger small mt-2" role="alert" data-error>{{ $message }}</div>@enderror @endif
        @error('p.brief')<div class="text-danger small mt-2" role="alert" data-error>{{ $message }}</div>@enderror
        <div class="pe-foot small muted">
          <p id="project-editor-help" class="mb-0">@if ($article)Le collage depuis Word ou Google Docs garde titres, gras, listes et liens. Un code au début du titre (DG-01, CM-12…) s’affiche en badge sur la fiche de l’étudiant.@else Tabulation : rubrique suivante. Le collage depuis Word ou Google Docs garde titres, gras, listes et liens. Les rubriques laissées vides n’apparaissent pas sur la fiche de l’étudiant.@endif</p>
          <span class="pe-count"><span x-show="rows"><b x-text="filled"></b> / <span x-text="rows"></span> rubriques · </span><span :class="{ 'text-danger': count > 20000 }"><span x-text="count.toLocaleString('fr-FR')">0</span> / 20 000 caractères</span></span>
        </div>
      </x-panel>

      <x-panel title="Fichiers joints" sub="Logos, photos, textes, gabarits : l’étudiant les télécharge depuis sa fiche projet.">
        <label class="dropzone pe-zone" for="project-files" :class="{ 'is-drop': zone }" @dragover.prevent="zone = true" @dragleave="zone = false" @drop.prevent="zone = false; addFiles($event.dataTransfer.files)">
          <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>
          <b>Glissez vos fichiers ici ou <span class="pe-browse">parcourez votre ordinateur</span></b>
          <span class="small" id="project-files-help">PDF, Word, Excel, PowerPoint, images, AI, PSD, INDD, ZIP, vidéo, audio, polices · {{ \App\Models\ProjectFile::MAX_MB }} Mo max. par fichier · {{ $restants > 0 ? 'encore '.$restants.' fichier'.($restants > 1 ? 's' : '').' possible'.($restants > 1 ? 's' : '') : 'limite de '.\App\Models\ProjectFile::MAX_FILES.' fichiers atteinte' }}</span>
        </label>
        <input type="file" id="project-files" class="visually-hidden" x-ref="picker" multiple accept="{{ collect(\App\Models\ProjectFile::EXTENSIONS)->map(fn ($e) => '.'.$e)->implode(',') }}" aria-describedby="project-files-help" @change="addFiles($event.target.files); $event.target.value = ''">
        <template x-for="(message, i) in refused" :key="i"><p class="small text-danger mt-2 mb-0" role="alert" x-text="message"></p></template>
        @foreach ($errors->get('fichiers') as $message)<p class="small text-danger mt-2 mb-0" role="alert" data-error>{{ $message }}</p>@endforeach
        @foreach (collect($errors->get('fichiers.*'))->flatten() as $message)<p class="small text-danger mt-2 mb-0" role="alert" data-error>{{ $message }}</p>@endforeach
        <div class="pe-progress" x-show="upload" x-cloak role="status">
          <span class="text-truncate">Envoi de <b x-text="upload?.name"></b></span><span x-text="(upload?.progress || 0) + ' %'"></span>
          <span class="pe-track"><i :style="`width:${upload?.progress || 0}%`"></i></span>
        </div>
        @if ($joints->isNotEmpty() || $fichiers)
          <ul class="pf-list mt-3">
            @foreach ($joints as $file)
              @php($off = in_array($file->id, $aRetirer, true))
              <x-project-file wire:key="joint-{{ $file->id }}" :name="$file->original_name" :size="$file->size" :off="$off" :note="$off ? 'sera retiré à l’enregistrement' : null">
                <a class="btn btn-quiet btn-sm btn-icon" href="{{ route('fichier.projet', $file) }}" title="Télécharger" aria-label="Télécharger {{ $file->original_name }}"><i class="fa-solid fa-download"></i></a>
                <button type="button" class="btn btn-ghost btn-sm" wire:click="basculerRetrait({{ $file->id }})" @click="dirty = true" aria-label="{{ $off ? 'Conserver' : 'Retirer' }} {{ $file->original_name }}">{{ $off ? 'Conserver' : 'Retirer' }}</button>
              </x-project-file>
            @endforeach
            @foreach ($fichiers as $i => $file)
              <x-project-file wire:key="nouveau-{{ $file->getFilename() }}" :name="$file->getClientOriginalName()" :size="$file->getSize()" note="à enregistrer">
                <button type="button" class="btn btn-ghost btn-sm" wire:click="retirerFichier({{ $i }})" wire:loading.attr="disabled" wire:target="retirerFichier" aria-label="Retirer {{ $file->getClientOriginalName() }}">Retirer</button>
              </x-project-file>
            @endforeach
          </ul>
        @endif
      </x-panel>
    </div>

    <aside class="pe-side" aria-label="Réglages du projet">
      <x-panel title="Publication">
        <div class="pe-fields">
          <div><label class="form-label" for="project-formation">Formation</label><select id="project-formation" class="form-select @error('p.formation_id') is-invalid @enderror" wire:model="p.formation_id" @disabled($assigned)>@foreach ($formations as $f)<option value="{{ $f->id }}">{{ $f->code }} — {{ $f->short_name }}</option>@endforeach</select>@error('p.formation_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div>
            <label class="form-label" for="project-type">Type / niveau</label>
            <input id="project-type" class="form-control @error('p.type') is-invalid @enderror" wire:model="p.type" maxlength="60" required>
            @error('p.type')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="pe-levels" role="group" aria-label="Niveaux courants">
              @foreach (['Débutant', 'Intermédiaire', 'Avancé', 'Mission complète', 'Projet'] as $level)
                <button type="button" class="pe-chip" data-level="{{ mb_strtolower($level) }}" @click="$wire.p.type = @js($level); dirty = true" :aria-pressed="$wire.p.type === @js($level)">{{ $level }}</button>
              @endforeach
            </div>
          </div>
          <label class="pe-publish" for="project-published">
            <span class="form-check form-switch m-0 p-0"><input class="form-check-input m-0" type="checkbox" role="switch" id="project-published" wire:model="p.published"></span>
            <span><b x-text="$wire.p.published ? 'Publié' : 'Brouillon'">{{ $p['published'] ? 'Publié' : 'Brouillon' }}</b><span class="small muted d-block" x-text="$wire.p.published ? 'Disponible pour attribution aux étudiants.' : 'Visible uniquement par l’équipe.'"></span></span>
          </label>
          <div class="pe-actions">
            <button class="btn btn-primary" type="submit" :disabled="saving || pending > 0"><i class="fa-solid fa-floppy-disk"></i><span x-text="saving ? 'Enregistrement…' : (pending ? 'Envoi des fichiers…' : 'Enregistrer le projet')">Enregistrer le projet</span></button>
            <a class="btn btn-ghost" href="{{ route('admin.projets', ['onglet' => 'catalogue']) }}" wire:navigate>Annuler</a>
          </div>
        </div>
      </x-panel>
    </aside>
  </form>
</div>
