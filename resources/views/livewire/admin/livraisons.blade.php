<div>
  <ul class="nav nav-tabs mb-3">
    @foreach (\App\Models\ResourcePurchase::LIVRAISON as $k => $l)<li class="nav-item"><button class="nav-link {{ $vue === $k ? 'active' : '' }}" wire:click="$set('vue','{{ $k }}')">{{ $l[0] }} <span class="tab-n">{{ $n[$k] ?? 0 }}</span></button></li>@endforeach
  </ul>
  <div class="panel tbl mb-4" wire:loading.class="wire-loading" wire:target="vue,partir,terminer">
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Commande</th><th>Acheteur</th><th>Livraison</th><th class="text-end">Payé</th><th></th></tr></thead><tbody>
      @forelse ($items as $x)
        <tr wire:key="l-{{ $x->id }}">
          <td><div class="lib-adm-t"><x-book :r="$x->resource" size="xs" /><div class="lr-m"><b title="{{ $x->resource->title }}">{{ $x->resource->title }}</b><small>× {{ $x->quantity }} · {{ $x->reference() }} · {{ $x->decided_at->translatedFormat('j M, H\hi') }}</small></div></div></td>
          <td @if ($x->student) style="min-width:270px" @endif>@if ($x->student)<x-etudiant-cellule :s="$x->student" />@else{{ $x->acheteur() }}<div class="small muted">{{ $x->buyer_email }}</div>@endif</td>
          <td class="small">@foreach (\App\Support\CommandePapier::lignes($x->delivery) as $k => $v)<div><span class="muted">{{ $k }} :</span> {{ $v }}</div>@endforeach</td>
          <td class="text-end text-nowrap"><b class="fw-sb">{{ fcfa($x->amount + $x->shipping) }}</b><div class="small muted">dont livraison {{ fcfa($x->shipping) }}</div></td>
          <td class="table-actions text-nowrap">
            <a class="btn btn-ghost btn-sm" href="{{ route('pdf.recu.livre', $x) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>Reçu</a>
            @if ($x->delivery_status === 'a_preparer')<button class="btn btn-primary btn-sm" wire:click="ouvrirDepart({{ $x->id }})">{{ ($x->delivery['retrait'] ?? false) ? 'Prête à retirer' : 'Expédier' }}</button>
            @elseif ($x->delivery_status === 'expedie')<button class="btn btn-primary btn-sm" wire:click="terminer({{ $x->id }})" wire:loading.attr="disabled"><i class="fa-solid fa-check"></i>{{ ($x->delivery['retrait'] ?? false) ? 'Retirée' : 'Livrée' }}</button>
            @else<span class="small muted">{{ $x->delivered_at?->translatedFormat('j M Y') }}</span>@endif
          </td>
        </tr>
      @empty
        <tr><td colspan="5"><x-empty title="Aucune commande ici" text="Les livres imprimés payés en ligne s’affichent dans cette page." /></td></tr>
      @endforelse
    </tbody></table></div>
  </div>
  <div class="mb-4">{{ $items->links() }}</div>

  <div id="zones"><x-panel title="Zones et frais de livraison" sub="L’acheteur choisit une zone ; ses frais s’ajoutent au prix du livre. Une commande déjà payée garde les frais du jour de l’achat.">
    <div class="stack gap-2">
      @foreach ($zones as $o)
        <div class="lib-dl-row border rounded-3 align-items-center" wire:key="z-{{ $o->id }}"><div><b class="text-start d-block">{{ $o->name }}</b><small class="muted">{{ $o->pickup ? 'Retrait sur place' : ($o->abroad ? 'Livraison à l’étranger' : 'Livraison') }}{{ $o->delay ? ' · '.$o->delay : '' }}{{ $o->active ? '' : ' · fermée' }}</small></div><div class="d-flex align-items-center gap-3"><b>{{ $o->fee ? fcfa($o->fee) : 'Gratuit' }}</b><button class="btn btn-ghost btn-sm" wire:click="editerZone({{ $o->id }})">Modifier</button></div></div>
      @endforeach
      <div><button class="btn btn-primary btn-sm mt-2" wire:click="editerZone"><i class="fa-solid fa-plus"></i>Ajouter une zone</button></div>
    </div>
  </x-panel></div>

  @if ($depart)
    <x-modal :title="($depart->delivery['retrait'] ?? false) ? 'Livre prêt à être retiré' : 'Expédier le livre'" icon="fa-truck">
      <p><b>{{ $depart->resource->title }}</b> × {{ $depart->quantity }}, pour {{ $depart->acheteur() }}.</p>
      <label class="form-label" for="lMsg">Message ajouté à l’e-mail (facultatif)</label>
      <textarea id="lMsg" class="form-control" rows="3" maxlength="300" wire:model="message" placeholder="Ex. : nom et numéro du livreur, horaires de retrait."></textarea>
      @error('message')<div class="small text-danger">{{ $message }}</div>@enderror
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="partir" wire:loading.attr="disabled">Confirmer et prévenir</button></x-slot:footer>
    </x-modal>
  @endif
  @if ($z)
    <x-modal :title="$z['id'] ? 'Modifier la zone' : 'Nouvelle zone'" icon="fa-location-dot">
      <div class="row g-3">
        <div class="col-12"><label class="form-label" for="zn">Nom</label><input id="zn" class="form-control" wire:model="z.name" maxlength="120" placeholder="Ex. : Abidjan, Bouaké, Bénin…">@error('z.name')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="zf">Frais (FCFA)</label><input id="zf" type="number" min="0" class="form-control" wire:model="z.fee">@error('z.fee')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="zd">Délai (facultatif)</label><input id="zd" class="form-control" wire:model="z.delay" maxlength="80" placeholder="Ex. : 2 à 3 jours">@error('z.delay')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" wire:model="z.pickup"> Retrait sur place : aucune adresse demandée</label>
          <label class="form-check"><input class="form-check-input" type="checkbox" wire:model="z.abroad"> À l’étranger : le pays est demandé</label>
          <label class="form-check"><input class="form-check-input" type="checkbox" wire:model="z.active"> Proposée aux acheteurs</label></div>
      </div>
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="enregistrerZone" wire:loading.attr="disabled">Enregistrer</button></x-slot:footer>
    </x-modal>
  @endif
</div>
