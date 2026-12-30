<div style="max-width:760px" class="stack">
  <x-panel title="Coordonnées de l'école" sub="Utilisées sur le site, dans les e-mails et sur les documents PDF">
    <form wire:submit="enregistrer" class="d-flex flex-column gap-3">
      @foreach ($labels as $k => [$label])
        @continue (in_array($k, ['ga4_measurement_id', 'meta_pixel_id']))
        <div><label class="form-label" for="s-{{ $k }}">{{ $label }}</label><input class="form-control @error('values.'.$k) is-invalid @enderror" id="s-{{ $k }}" wire:model="values.{{ $k }}">@error('values.'.$k)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
      @endforeach
      <div><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i>Enregistrer</button></div>
    </form>
  </x-panel>
  <x-panel title="Mesure d'audience" sub="Renseignez les identifiants pour activer le suivi : le bandeau de consentement s'affiche automatiquement et les outils ne se chargent qu'après accord du visiteur.">
    <form wire:submit="enregistrer" class="d-flex flex-column gap-3">
      <div><label class="form-label" for="s-ga4_measurement_id">{{ $labels['ga4_measurement_id'][0] }}</label><input class="form-control @error('values.ga4_measurement_id') is-invalid @enderror" id="s-ga4_measurement_id" wire:model="values.ga4_measurement_id" placeholder="G-XXXXXXXXXX">@error('values.ga4_measurement_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
      <div><label class="form-label" for="s-meta_pixel_id">{{ $labels['meta_pixel_id'][0] }}</label><input class="form-control @error('values.meta_pixel_id') is-invalid @enderror" id="s-meta_pixel_id" wire:model="values.meta_pixel_id" placeholder="1234567890123456">@error('values.meta_pixel_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
      <p class="small muted mb-0">Événements suivis : <code>generate_lead</code> (préinscription), <code>whatsapp_click</code>. Le suivi interne (<a href="{{ route('admin.audience') }}" wire:navigate>Audience</a>) reste actif indépendamment de ces outils.</p>
      <div><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i>Enregistrer</button></div>
    </form>
  </x-panel>
  <div id="xpaye"><x-panel title="Paiement en ligne XPaye" sub="Pour les livres payants et les tranches de formation, premier versement exclu. Les montants sont ceux que vous fixez ; tout est enregistré dès le paiement confirmé.">
    @if ($xp['cle'])
      @php($live = str_starts_with($xp['cle'], 'xp_live_'))
      <div class="lib-dl mb-3">
        <div class="lib-dl-row"><span>État</span><b><x-pill :tone="$live ? 'ok' : 'warn'">{{ $live ? 'Actif, argent réel' : 'Mode test' }}</x-pill></b></div>
        <div class="lib-dl-row"><span>Compte marchand</span><b>{{ $xp['marchand'] ?: '—' }}</b></div>
        <div class="lib-dl-row"><span>Clé secrète</span><b class="mono">••••{{ substr($xp['cle'], -4) }}</b></div>
        <div class="lib-dl-row"><span>Notifications de paiement</span><b><x-pill :tone="$xp['webhook'] ? 'ok' : 'warn'">{{ $xp['webhook'] ? 'Branchées' : 'À brancher' }}</x-pill></b></div>
      </div>
      @unless ($xp['webhook'])<p class="small">Dans XPaye, ouvrez <b>Développeurs › Clés d’API et webhooks</b>, ajoutez l’adresse <code>{{ route('webhook.xpaye') }}</code> avec les événements <code>payment.*</code>, puis collez ci-dessous le secret obtenu. En attendant, les paiements sont vérifiés toutes les 5 minutes.</p>@endunless
    @endif
    <form wire:submit="connecterXpaye" class="d-flex flex-column gap-3" autocomplete="off">
      <div><label class="form-label" for="xp-cle">{{ $xp['cle'] ? 'Remplacer la clé secrète' : 'Clé secrète' }}</label><input id="xp-cle" type="password" autocomplete="off" class="form-control mono @error('xpCle') is-invalid @enderror" wire:model="xpCle" placeholder="xp_live_sk_… ou xp_test_sk_…">@error('xpCle')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="small muted mt-1">XPaye › Développeurs › Clés d’API et webhooks. Elle est essayée, puis chiffrée ; elle ne s’affiche plus ensuite.</div></div>
      @if ($xp['cle'] && ! $xp['webhook'])<div><label class="form-label" for="xp-secret">Secret des notifications</label><input id="xp-secret" type="password" autocomplete="off" class="form-control mono @error('xpSecret') is-invalid @enderror" wire:model="xpSecret" placeholder="whsec_…">@error('xpSecret')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>@endif
      <div><label class="form-label" for="xp-frais">Frais XPaye payés par l’étudiant</label><div class="input-group" style="max-width:180px"><input id="xp-frais" class="form-control @error('xpFrais') is-invalid @enderror" inputmode="decimal" wire:model="xpFrais"><span class="input-group-text">%</span></div>@error('xpFrais')<div class="small text-danger mt-1">{{ $message }}</div>@enderror<div class="small muted mt-1">Reprenez le taux de XPaye › Mon compte › Tarification. Il s’ajoute au prix du livre ou à la tranche, et l’étudiant voit le détail avant de payer. Mettez 0 pour prendre les frais à votre charge.</div></div>
      <div><label class="form-label" for="xp-mat">Matricule de l’étudiant d’essai</label><input id="xp-mat" class="form-control mono @error('xpMatricule') is-invalid @enderror" wire:model="xpMatricule" placeholder="EVC-26-0000">@error('xpMatricule')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="small muted mt-1">Avec une clé de test, lui seul voit le bouton de paiement.</div></div>
      <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="connecterXpaye"><i class="fa-solid fa-plug"></i><span wire:loading.remove wire:target="connecterXpaye">Enregistrer et vérifier</span><span wire:loading wire:target="connecterXpaye">Vérification…</span></button>
        @if ($xp['cle'])<button class="btn btn-quiet" type="button" wire:click="deconnecterXpaye" wire:confirm="Désactiver le paiement en ligne ? Les étudiants ne verront plus le bouton.">Désactiver</button>@endif</div>
    </form>
  </x-panel></div>
</div>
