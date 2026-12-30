@php($max = max(1, (int) $lignes->max('total')))
@php($premier = $lignes->sortByDesc('total')->first())
<div>
  <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
    <div class="btn-group" role="group" aria-label="Période">@foreach ([7 => '7 jours', 30 => '30 jours', 90 => '90 jours', 0 => 'Depuis le début'] as $j => $l)<button type="button" class="btn btn-sm {{ $p === $j ? 'btn-primary' : 'btn-quiet' }}" wire:click="$set('periode', {{ $j }})" aria-pressed="{{ $p === $j ? 'true' : 'false' }}">{{ $l }}</button>@endforeach</div>
    <select class="form-select" style="max-width:250px" wire:model.live="tri" aria-label="Trier les livres"><option value="total">Les plus consultés</option><option value="vitrine">Vitrine : plus consultés</option><option value="bibliotheque">Étudiants : plus consultés</option><option value="ventes">Les plus vendus</option><option value="montant">Meilleures recettes</option></select>
  </div>
  <div class="stat-grid mb-4">
    <x-kpi label="Consultations" :value="number_format($lignes->sum('total'), 0, ',', ' ')" icon="fa-eye" tone="lav" sub="vitrine et bibliothèque" />
    <x-kpi label="Sur la vitrine" :value="number_format($lignes->sum('vitrine'), 0, ',', ' ')" icon="fa-store" tone="cor" sub="visiteurs du site" />
    <x-kpi label="Par les étudiants" :value="number_format($lignes->sum('bibliotheque'), 0, ',', ' ')" icon="fa-user-graduate" tone="warn" sub="dans MY EVC" />
    <x-kpi label="Livres vendus" :value="$lignes->sum('ventes')" icon="fa-cart-shopping" tone="ok" :sub="fcfa($lignes->sum('montant'))" />
  </div>
  @if ($premier?->total)<p class="mb-3">Le plus consulté : <b>{{ $premier->livre->title }}</b>, {{ $premier->total }} consultation{{ $premier->total > 1 ? 's' : '' }}.</p>@endif
  <div class="panel tbl" wire:loading.class="wire-loading"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Livre</th><th style="min-width:170px">Consultations</th><th class="text-end">Vitrine</th><th class="text-end">Étudiants</th><th>Provenance principale</th><th class="text-end">Ventes</th></tr></thead><tbody>
    @forelse ($lignes as $x)
      <tr wire:key="s-{{ $x->livre->id }}">
        <td><div class="lib-adm-t"><x-book :r="$x->livre" size="xs" /><div class="lr-m"><b title="{{ $x->livre->title }}">{{ $x->livre->title }}</b><small>{{ $x->livre->published ? $x->livre->prixAffiche() : 'Brouillon' }}</small></div></div></td>
        <td><div class="d-flex align-items-center gap-2"><b style="min-width:34px">{{ $x->total }}</b><span class="flex-grow-1 rounded-pill" style="height:8px;background:var(--line)" aria-hidden="true"><span class="d-block rounded-pill h-100" style="width:{{ round(100 * $x->total / $max) }}%;background:var(--accent)"></span></span></div></td>
        <td class="text-end">{{ $x->vitrine }}<div class="small muted text-nowrap">{{ $x->visiteurs }} visiteur{{ $x->visiteurs > 1 ? 's' : '' }}</div></td>
        <td class="text-end">{{ $x->bibliotheque }}<div class="small muted text-nowrap">{{ $x->etudiants }} étudiant{{ $x->etudiants > 1 ? 's' : '' }}</div></td>
        <td class="small">{{ $x->canal ?? '—' }}</td>
        <td class="text-end">{{ $x->ventes }}<div class="small muted text-nowrap">{{ fcfa($x->montant) }}</div>@if ($x->conversion)<div class="small muted text-nowrap">{{ str_replace('.', ',', (string) $x->conversion) }} % des visiteurs</div>@endif</td>
      </tr>
    @empty
      <tr><td colspan="6"><x-empty title="Aucun livre en vente" text="Les consultations de vos livres payants s’afficheront ici." /></td></tr>
    @endforelse
  </tbody></table></div></div>
  <p class="small muted mt-3 mb-0">Vitrine : pages de vente ouvertes par des visiteurs non connectés, robots exclus. Étudiants : fiches ouvertes dans la bibliothèque, comptées depuis l’installation de cette page. « % des visiteurs » : achats publics rapportés aux visiteurs uniques de la vitrine.</p>
</div>
