<div class="u-grid u-2-1 align-items-start">
  <div class="stack">
    <x-panel title="Pixels et mesure d'audience" sub="Connectez vos outils de suivi : le bandeau de consentement s'affiche automatiquement dès qu'un outil est renseigné et les scripts ne se chargent qu'après accord du visiteur.">
      <form wire:submit="enregistrer" class="d-flex flex-column gap-3">
        <div>
          <label class="form-label" for="m-ga4">Google Analytics 4 — ID de mesure</label>
          <div class="input-group">
            <span class="input-group-text"><i class="fa-brands fa-google"></i></span>
            <input class="form-control @error('ga4') is-invalid @enderror" id="m-ga4" wire:model="ga4" placeholder="G-XXXXXXXXXX" autocomplete="off">
          </div>
          <small class="muted">analytics.google.com → Administration → Flux de données → votre flux web → ID de mesure</small>
          @error('ga4')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <div>
          <label class="form-label" for="m-pixel">Meta Pixel (Facebook / Instagram) — ID du pixel</label>
          <div class="input-group">
            <span class="input-group-text"><i class="fa-brands fa-meta"></i></span>
            <input class="form-control @error('pixel') is-invalid @enderror" id="m-pixel" wire:model="pixel" placeholder="1234567890123456" autocomplete="off" inputmode="numeric">
          </div>
          <small class="muted">business.facebook.com → Events Manager → votre pixel → Paramètres → ID du pixel</small>
          @error('pixel')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <div><button class="btn btn-primary" type="submit"><i class="fa-solid fa-plug"></i>Connecter</button></div>
      </form>
    </x-panel>
    <x-panel title="Événements suivis">
      <div class="lib-dl">
        <div class="lib-dl-row"><span>generate_lead</span><b>Préinscription envoyée</b></div>
        <div class="lib-dl-row"><span>whatsapp_click</span><b>Clic sur un bouton WhatsApp</b></div>
        <div class="lib-dl-row"><span>pages vues</span><b>Toutes les pages publiques (GA4)</b></div>
      </div>
      <p class="small muted mb-0 mt-3">Laissez un champ vide pour désactiver l'outil correspondant. Aucun script tiers n'est chargé tant que le visiteur n'a pas donné son accord.</p>
    </x-panel>
  </div>
  <div class="stack">
    <x-panel title="État des connexions">
      <div class="d-flex flex-column gap-2">
        <div class="d-flex align-items-center gap-2"><i class="fa-brands fa-google"></i>Google Analytics 4 @if ($ga4)<x-pill tone="ok">Configuré</x-pill>@else<x-pill tone="mute" nodot>Non configuré</x-pill>@endif</div>
        <div class="d-flex align-items-center gap-2"><i class="fa-brands fa-meta"></i>Meta Pixel @if ($pixel)<x-pill tone="ok">Configuré</x-pill>@else<x-pill tone="mute" nodot>Non configuré</x-pill>@endif</div>
        <p class="small muted mb-0 mt-1">Le format de l'identifiant est contrôlé ; l'existence réelle du pixel n'est pas vérifiable côté serveur — testez avec Meta Pixel Helper ou GA DebugView après connexion.</p>
      </div>
    </x-panel>
    <x-panel title="Suivi interne (déjà actif)">
      <div class="d-flex flex-column gap-2 small">
        <span><b>{{ $visites7j }}</b> visites sur 7 jours</span>
        <span><b>{{ $visites30j }}</b> visites sur 30 jours</span>
      </div>
      <p class="small muted mt-2 mb-2">Le site mesure déjà son audience sans outil externe : visites, provenance des campagnes, pays, appareils.</p>
      <a class="btn btn-ghost btn-sm" href="{{ route('admin.audience') }}" wire:navigate><i class="fa-solid fa-chart-line"></i>Ouvrir l'audience du site</a>
    </x-panel>
  </div>
</div>
