            <div class="an-picture" x-show="picture && editing" x-cloak :style="`top:${pictureTop}px`" role="group" aria-label="Image sélectionnée">
              <label class="small" for="image-alt-{{ $uid ?? 'article' }}">Description de l’image</label>
              <input id="image-alt-{{ $uid ?? 'article' }}" x-ref="alt" class="form-control" maxlength="180" x-model="alt" placeholder="Ex. : remise des certificats de la promo 2026" @input.stop @change.stop @keydown.enter.prevent="describe()">
              <div class="d-flex gap-2"><button type="button" class="btn btn-primary btn-sm" @click="describe()">Valider</button><button type="button" class="btn btn-ghost btn-sm" @click="removePicture()">Supprimer l’image</button></div>
            </div>
