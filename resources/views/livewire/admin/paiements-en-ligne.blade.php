<div wire:poll.30s.visible>
  @if (! $actif)<div class="alert-strip as-info mb-3"><i class="fa-solid fa-circle-info"></i><span>Le paiement en ligne n’est pas encore activé. @can('admin.parametres')<a href="{{ route('admin.parametres') }}#xpaye" wire:navigate>Ajouter la clé XPaye</a>@endcan</span></div>
  @elseif (! $live)<div class="alert-strip as-warn mb-3"><i class="fa-solid fa-flask"></i><span><b>Mode test :</b> seul l’étudiant d’essai voit le bouton de paiement, et rien n’est enregistré dans les comptes.</span></div>@endif
  <div class="stat-grid mb-4">
    <x-kpi label="Reçu en ligne" :value="fcfa($total)" icon="fa-credit-card" tone="ok" :sub="$nb.' paiement(s) confirmé(s)'" />
    <x-kpi label="Frais XPaye" :value="fcfa($frais)" icon="fa-percent" tone="cor" sub="retenus par XPaye" />
    <x-kpi label="Net attendu" :value="fcfa($total - $frais)" icon="fa-wallet" tone="lav" sub="avant reversement" />
    <x-kpi label="À vérifier" :value="$incidents" icon="fa-triangle-exclamation" tone="warn" sub="à traiter à la main" />
  </div>
  <div class="filters-row mb-3"><select class="form-select" style="max-width:240px" wire:model.live="statut" aria-label="Statut"><option value="">Tous les statuts</option>@foreach (\App\Models\OnlinePayment::STATUSES as $k => $s)<option value="{{ $k }}">{{ $s[0] }}</option>@endforeach</select></div>
  <div class="panel tbl"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Date</th><th>Payeur</th><th>Objet</th><th>Moyen</th><th class="text-end">Montant</th><th class="text-end">Statut</th></tr></thead><tbody>
    @forelse ($items as $x)
      <tr wire:key="op-{{ $x->id }}">
        <td class="small text-nowrap">{{ $x->created_at->translatedFormat('j M Y, H:i') }}<div class="muted mono">{{ $x->reference }}</div></td>
        <td @if ($x->student) style="min-width:240px" @endif>@if ($x->student)<x-etudiant-cellule :s="$x->student" />@else{{ $x->acheteur() }}<div class="small muted text-break">{{ $x->buyer_email }} · lien partagé</div>@endif</td>
        <td class="small" style="min-width:170px">{{ $x->objet() }}@if (! $x->livemode) <x-pill tone="warn" nodot>Essai</x-pill>@endif @if ($x->message)<div class="muted">{{ $x->message }}</div>@endif</td>
        <td class="small">{{ $x->method ? $x->moyen() : '—' }}</td>
        <td class="text-end fw-sb text-nowrap">{{ fcfa($x->amount) }}<div class="small muted text-wrap">{{ $x->kind === 'formation' ? 'tranche' : 'livre' }} {{ fcfa($x->prix()) }}@if ($x->fee) · frais {{ fcfa($x->fee) }}@endif</div></td>
        <td class="text-end"><x-pill :tone="\App\Models\OnlinePayment::STATUSES[$x->status][1]">{{ \App\Models\OnlinePayment::STATUSES[$x->status][0] }}</x-pill><div class="d-flex flex-column align-items-end gap-2 mt-2">@if ($x->payment)<a class="btn btn-ghost btn-sm" href="{{ route('pdf.recu', $x->payment) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>Reçu</a>@endif @if ($x->purchase)<a class="btn btn-ghost btn-sm" href="{{ route('pdf.recu.livre', $x->purchase) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>Reçu</a>@endif @if (! in_array($x->status, ['reussi', 'a_verifier']) && $x->provider_id)<button class="btn btn-ghost btn-sm" wire:click="verifier({{ $x->id }})" wire:loading.attr="disabled">Vérifier</button>@endif</div></td>
      </tr>
    @empty
      <tr><td colspan="6"><x-empty title="Aucun paiement en ligne" text="Les livres et les tranches payés par XPaye s’afficheront ici." /></td></tr>
    @endforelse
  </tbody></table></div></div>
  <div class="mt-3">{{ $items->links() }}</div>
</div>
