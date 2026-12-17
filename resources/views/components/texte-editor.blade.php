@props(['field', 'label', 'max' => 3000, 'placeholder' => 'Écrivez ici…', 'images' => false, 'aide' => null, 'apercu' => false, 'petit' => true])
{{-- Éditeur de texte de la RECO 60. Avec des images, le bouton d'enregistrement porte data-attend-images : il attend la fin des envois. --}}
@php($uid = \Illuminate\Support\Str::slug(str_replace('.', '-', $field)))
<div {{ $attributes }} x-data="evcArticleEditor($wire, @js(['field' => $field, 'subject' => 'Cette fiche', 'blankAlt' => true, 'hints' => (object) [], 'extensions' => [], 'maxMb' => 0, 'images' => $images ? \App\Models\ProjectFile::IMAGES : [], 'imageMaxMb' => \App\Models\ProjectFile::IMAGE_MAX_MB, 'tempImage' => \App\Support\ProjectBrief::TEMP_IMAGE, 'cover' => '', 'draft' => false]))"
     x-effect="evcAttendre($el, pending)" @texte-enregistre.window="dirty = false">
  @if ($aide || $apercu)
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <p class="small muted mb-0" style="max-width:56ch">{{ $aide }}</p>
    @if ($apercu)<div class="pe-tabs" role="group" aria-label="Affichage">
      <button type="button" @click="editing = true" :aria-pressed="editing" aria-pressed="true"><i class="fa-solid fa-pen" aria-hidden="true"></i>Écrire</button>
      <button type="button" @click="closePicture(); editing = false" :aria-pressed="!editing" aria-pressed="false"><i class="fa-solid fa-eye" aria-hidden="true"></i>Aperçu</button>
    </div>@endif
  </div>
  @endif
  <div class="project-editor pe-editor pe-article an-editor is-compact {{ $petit ? 'is-petit' : '' }}" wire:ignore :class="{ 'is-preview': !editing, 'is-drop': dropping }"
       @dragenter="dragOver($event)" @dragover="dragOver($event)" @dragleave="if (!$el.contains($event.relatedTarget)) dropping = false" @drop.prevent="drop($event)">
    @include('livewire.partials.editeur-outils')
    <div class="pe-canvas" x-ref="canvas">
      <div class="project-sheet is-article"><div class="project-sheet-content project-brief">
        <div x-ref="body" class="project-editor-body project-brief" data-placeholder="{{ $placeholder }}" contenteditable="true" :contenteditable="editing" role="textbox" tabindex="0" aria-label="{{ $label }}" aria-multiline="true" :aria-readonly="!editing"
             @input="typed()" @beforeinput="beforeInput($event)" @paste="paste($event)" @keydown="keys($event)" @dragstart.prevent @click="if (!editing && $event.target.closest('a')) $event.preventDefault(); pick($event)"></div>
      </div></div>
      @if ($images)@include('livewire.partials.editeur-image')@endif
      <div class="pe-drop" x-show="dropping" x-cloak><span><i class="fa-solid fa-image"></i>Déposez l’image à l’endroit voulu dans le texte</span></div>
    </div>
  </div>
  @if ($images)<input type="file" class="d-none" x-ref="imagePicker" multiple accept="image/jpeg,image/png,image/webp,image/gif" aria-label="Choisir des images" @input.stop @change.stop="addImages($event.target.files); $event.target.value = ''">@endif
  <template x-for="(message, i) in [...refused, ...refusedImages]" :key="i"><p class="small text-danger mt-2 mb-0" role="alert" x-text="message"></p></template>
  @foreach (collect($images && ! $petit ? [$field, 'images'] : [$field])->flatMap(fn ($c) => $errors->get($c)) as $message)<p class="small text-danger mt-2 mb-0" role="alert" data-error>{{ $message }}</p>@endforeach
  <div class="pe-foot small muted"><p class="mb-0" role="status" x-text="pending ? 'Envoi de l’image…' : ''"></p><span class="pe-count" x-show="count > {{ $petit ? (int) ($max * .6) : 0 }}" :class="{ 'text-danger': count > {{ $max }} }"><span x-text="count.toLocaleString('fr-FR')">0</span> / {{ number_format($max, 0, ',', ' ') }} caractères</span></div>
</div>
