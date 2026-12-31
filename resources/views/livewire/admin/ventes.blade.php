<div wire:poll.30s.visible>
  <div class="stat-grid mb-4">
    <x-kpi label="À vérifier" :value="$n['en_attente'] ?? 0" icon="fa-hourglass-half" tone="warn" sub="paiements déclarés" />
    <x-kpi label="Livres vendus" :value="$n['valide'] ?? 0" icon="fa-book" tone="lav" sub="paiements confirmés" />
    <x-kpi label="Ventes du mois" :value="fcfa($mois)" icon="fa-calendar" tone="cor" :sub="ucfirst(now()->translatedFormat('F Y'))" />
    <x-kpi label="Total des ventes" :value="fcfa($total)" icon="fa-cart-shopping" tone="ok" sub="à part des versements de formation" />
  </div>
  <ul class="nav nav-tabs mb-3">
    @foreach (\App\Models\ResourcePurchase::STATUSES as $k => $x)
      <li class="nav-item"><button class="nav-link {{ $vue === $k ? 'active' : '' }}" wire:click="$set('vue','{{ $k }}')">{{ $x[0] }} <span class="tab-n">{{ $n[$k] ?? 0 }}</span></button></li>
    @endforeach
  </ul>
  <div class="panel tbl" wire:loading.class="wire-loading" wire:target="vue,valider,refuser">
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Livre</th><th>Acheteur</th><th>Paiement</th><th class="text-end">Montant</th><th>Date</th><th></th></tr></thead><tbody>
      @forelse ($items as $x)
        <tr wire:key="v-{{ $x->id }}">
          <td><div class="lib-adm-t"><x-book :r="$x->resource" size="xs" /><div class="lr-m"><b title="{{ $x->resource->title }}">{{ $x->resource->title }}</b><small>{{ $x->reference() }} · {{ $x->papier() ? 'Imprimé × '.$x->quantity : 'Numérique' }}</small></div></div></td>
          <td @if ($x->student) style="min-width:270px" @endif>@if ($x->student)<x-etudiant-cellule :s="$x->student" />@else{{ $x->acheteur() }}<div class="small muted">{{ $x->buyer_email }}</div><x-pill tone="lav" nodot>Lien partagé</x-pill>@endif</td>
          <td class="small">{{ $x->method }}<div class="muted">{{ $x->transaction_ref ?: 'Sans référence' }}</div>@if ($x->reason)<div class="text-danger">{{ $x->reason }}</div>@endif</td>
          <td class="text-end fw-sb text-nowrap">{{ fcfa($x->amount) }}@if ($x->shipping)<div class="small muted">+ livraison {{ fcfa($x->shipping) }}</div>@endif</td>
          <td class="small text-nowrap">{{ ($x->decided_at ?? $x->updated_at)->translatedFormat('j M Y') }}</td>
          <td class="table-actions text-nowrap">
            @if ($x->proof_path)<a class="btn btn-ghost btn-sm" href="{{ route('fichier.achat', $x) }}" target="_blank" rel="noopener"><i class="fa-solid fa-paperclip"></i>Preuve</a>@endif
            @if ($x->status === 'valide')<a class="btn btn-ghost btn-sm" href="{{ route('pdf.recu.livre', $x) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>Reçu</a>@endif
            @if ($x->status === 'en_attente')
              <button class="btn btn-primary btn-sm" wire:click="valider({{ $x->id }})" wire:confirm="Confirmer que {{ fcfa($x->amount) }} ont bien été reçus de {{ $x->acheteur() }} ?" wire:loading.attr="disabled"><i class="fa-solid fa-check"></i>Confirmer</button>
              <button class="btn btn-quiet btn-sm" wire:click="ouvrirRefus({{ $x->id }})">Refuser</button>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="6"><x-empty title="Aucun achat ici" text="Les paiements déclarés par les étudiants pour les livres payants s’affichent dans cette page." /></td></tr>
      @endforelse
    </tbody></table></div>
  </div>
  <div class="mt-3">{{ $items->links() }}</div>
  @if ($refusId)
    <x-modal title="Refuser ce paiement" icon="fa-circle-xmark">
      <label class="form-label" for="vMotif">Motif envoyé à l’étudiant</label>
      <textarea id="vMotif" class="form-control @error('motif') is-invalid @enderror" rows="3" maxlength="300" wire:model="motif" placeholder="Ex. : la référence ne correspond à aucun paiement reçu."></textarea>
      @error('motif')<div class="invalid-feedback">{{ $message }}</div>@enderror
      <p class="small muted mt-2 mb-0">L’étudiant pourra corriger et déclarer à nouveau son paiement.</p>
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="refuser" wire:loading.attr="disabled">Refuser et prévenir</button></x-slot:footer>
    </x-modal>
  @endif
</div>
