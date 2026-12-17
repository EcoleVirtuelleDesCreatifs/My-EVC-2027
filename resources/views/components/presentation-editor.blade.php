@props(['field' => 'c.description', 'label' => 'Présentation de l’entreprise'])
{{-- Éditeur de la présentation d'une entreprise RECO 60. Le bouton d'enregistrement porte data-attend-images : il attend la fin des envois. --}}
<div {{ $attributes }} x-data="evcArticleEditor($wire, @js(['field' => $field, 'subject' => 'Cette fiche', 'blankAlt' => true, 'hints' => (object) [], 'extensions' => [], 'maxMb' => 0, 'images' => \App\Models\ProjectFile::IMAGES, 'imageMaxMb' => \App\Models\ProjectFile::IMAGE_MAX_MB, 'tempImage' => \App\Support\ProjectBrief::TEMP_IMAGE, 'cover' => '', 'draft' => false]))"
     x-effect="document.querySelectorAll('[data-attend-images]').forEach(b => b.disabled = pending > 0)" @texte-enregistre.window="dirty = false">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <p class="small muted mb-0" style="max-width:56ch">Racontez votre histoire, votre savoir-faire, ce qui vous distingue. Ajoutez des photos de vos produits, de votre équipe ou de vos locaux.</p>
    <div class="pe-tabs" role="group" aria-label="Affichage">
      <button type="button" @click="editing = true" :aria-pressed="editing" aria-pressed="true"><i class="fa-solid fa-pen" aria-hidden="true"></i>Écrire</button>
      <button type="button" @click="closePicture(); editing = false" :aria-pressed="!editing" aria-pressed="false"><i class="fa-solid fa-eye" aria-hidden="true"></i>Aperçu</button>
    </div>
  </div>
  <div class="project-editor pe-editor pe-article an-editor is-compact" wire:ignore :class="{ 'is-preview': !editing, 'is-drop': dropping }"
       @dragenter="dragOver($event)" @dragover="dragOver($event)" @dragleave="if (!$el.contains($event.relatedTarget)) dropping = false" @drop.prevent="drop($event)">
    @include('livewire.partials.editeur-outils')
    <div class="pe-canvas" x-ref="canvas">
      <div class="project-sheet is-article"><div class="project-sheet-content project-brief">
        <div x-ref="body" class="project-editor-body project-brief" data-placeholder="Présentez votre entreprise ici…" contenteditable="true" :contenteditable="editing" role="textbox" tabindex="0" aria-label="{{ $label }}" aria-multiline="true" :aria-readonly="!editing"
             @input="typed()" @beforeinput="beforeInput($event)" @paste="paste($event)" @keydown="keys($event)" @dragstart.prevent @click="if (!editing && $event.target.closest('a')) $event.preventDefault(); pick($event)"></div>
      </div></div>
      @include('livewire.partials.editeur-image')
      <div class="pe-drop" x-show="dropping" x-cloak><span><i class="fa-solid fa-image"></i>Déposez l’image à l’endroit voulu dans le texte</span></div>
    </div>
  </div>
  <input type="file" class="d-none" x-ref="imagePicker" multiple accept="image/jpeg,image/png,image/webp,image/gif" aria-label="Choisir des images" @input.stop @change.stop="addImages($event.target.files); $event.target.value = ''">
  <template x-for="(message, i) in [...refused, ...refusedImages]" :key="i"><p class="small text-danger mt-2 mb-0" role="alert" x-text="message"></p></template>
  @foreach (collect([$field, 'images'])->flatMap(fn ($c) => $errors->get($c)) as $message)<p class="small text-danger mt-2 mb-0" role="alert" data-error>{{ $message }}</p>@endforeach
  <div class="pe-foot small muted"><p class="mb-0" role="status" x-text="pending ? 'Envoi de l’image…' : (dirty ? 'Pensez à enregistrer la fiche.' : '')"></p><span class="pe-count" :class="{ 'text-danger': count > {{ \App\Models\RecoCompany::PRESENTATION_MAX }} }"><span x-text="count.toLocaleString('fr-FR')">0</span> / {{ number_format(\App\Models\RecoCompany::PRESENTATION_MAX, 0, ',', ' ') }} caractères</span></div>
</div>
