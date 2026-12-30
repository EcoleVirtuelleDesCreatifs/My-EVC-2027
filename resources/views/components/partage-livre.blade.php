@props(['r'])
{{-- Partage du lien d'achat d'un livre : la page ouverte est publique et se paie sans compte. --}}
@php($texte = '« '.$r->title.' », un livre de l’École Virtuelle des Créatifs :')
@php($u = fn ($reseau) => rawurlencode($r->lienPublic($reseau)))
@php($reseaux = [
    ['WhatsApp', 'fa-whatsapp', 'https://wa.me/?text='.rawurlencode($texte.' ').$u('whatsapp')],
    ['Facebook', 'fa-facebook-f', 'https://www.facebook.com/sharer/sharer.php?u='.$u('facebook')],
    ['LinkedIn', 'fa-linkedin-in', 'https://www.linkedin.com/sharing/share-offsite/?url='.$u('linkedin')],
    ['Telegram', 'fa-telegram', 'https://t.me/share/url?url='.$u('telegram').'&text='.rawurlencode($texte)],
    ['X', 'fa-x-twitter', 'https://twitter.com/intent/tweet?url='.$u('x').'&text='.rawurlencode($texte)],
])
<section class="partage-livre" aria-labelledby="partage-{{ $r->id }}" wire:key="partage-{{ $r->id }}"
  x-data="{ ok: false, natif: !!navigator.share, lien: @js($r->lienPublic()),
    copier() { const fait = () => { this.ok = true; setTimeout(() => this.ok = false, 2500) }; const champ = this.$refs.lien;
      const secours = () => { champ.focus(); champ.select(); if (document.execCommand('copy')) fait() };
      navigator.clipboard ? navigator.clipboard.writeText(this.lien).then(fait, secours) : secours() } }">
  <h4 id="partage-{{ $r->id }}">Partager ce livre</h4>
  <p class="small muted mb-2">Prix pour vos contacts : <b>{{ $r->prixAffiche(true) }}</b> ; votre prix étudiant vous est réservé. Ils paient en ligne, sans compte, et reçoivent leur livre par e-mail{{ $r->papier() ? ' ou en livraison' : '' }}. Partagez ce lien, jamais le fichier.</p>
  <div class="pl-boutons">
    @foreach ($reseaux as [$nom, $icone, $href])<a class="btn btn-ghost btn-sm" href="{{ $href }}" target="_blank" rel="noopener"><i class="fa-brands {{ $icone }}" aria-hidden="true"></i>{{ $nom }}</a>@endforeach
    <button type="button" class="btn btn-ghost btn-sm" x-show="natif" x-cloak x-on:click="navigator.share({ title: @js($r->title), text: @js($texte), url: lien }).catch(() => {})"><i class="fa-solid fa-share-nodes" aria-hidden="true"></i>Autre appli</button>
  </div>
  <div class="input-group mt-2">
    <input class="form-control" x-ref="lien" value="{{ $r->lienPublic() }}" readonly aria-label="Lien d’achat du livre" x-on:focus="$el.select()">
    <button type="button" class="btn btn-primary" x-on:click="copier()"><i class="fa-solid" :class="ok ? 'fa-check' : 'fa-copy'" aria-hidden="true"></i><span x-text="ok ? 'Lien copié' : 'Copier'" aria-live="polite">Copier</span></button>
  </div>
</section>
