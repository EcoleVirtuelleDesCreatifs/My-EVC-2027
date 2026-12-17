{{-- Barre d'outils de l'éditeur façon article (evcArticleEditor). --}}
          <div class="pe-bar" x-show="editing">
            <div class="pe-tools" role="toolbar" aria-label="Mise en forme du texte{{ isset($label) ? ' : '.$label : '' }}">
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
                @if ($images ?? true)<button type="button" @mousedown.prevent @click="pickImage()" title="Insérer une image dans le texte" aria-label="Insérer une image"><i class="fa-solid fa-image"></i></button>@endif
                <button type="button" @mousedown.prevent @click="addRule()" title="Ligne de séparation" aria-label="Insérer une ligne de séparation"><i class="fa-solid fa-minus"></i></button>
                <button type="button" @mousedown.prevent @click="clearFormat()" title="Effacer la mise en forme" aria-label="Effacer la mise en forme"><i class="fa-solid fa-eraser"></i></button>
              </span>
            </div>
            <div class="pe-pop" x-show="linking" x-cloak @keydown.escape.stop="closeLink()">
              <label class="visually-hidden" for="pe-link-{{ $uid ?? 'article' }}">Adresse du lien</label>
              <input id="pe-link-{{ $uid ?? 'article' }}" x-ref="link" class="form-control" type="text" inputmode="url" x-model="linkUrl" placeholder="https://… ou adresse e-mail" :aria-invalid="linkError !== ''" @input.stop @change.stop @keydown.enter.prevent="applyLink()">
              <button type="button" class="btn btn-primary btn-sm" @click="applyLink()">Appliquer</button>
              <button type="button" class="btn btn-ghost btn-sm" x-show="active.link" @click="removeLink()">Retirer le lien</button>
              <button type="button" class="btn btn-quiet btn-sm" @click="closeLink()">Fermer</button>
              <span class="small text-danger w-100" role="alert" x-show="linkError" x-text="linkError"></span>
            </div>
          </div>
