<div>
  <ul class="nav nav-tabs mb-3">
    @foreach (\App\Livewire\Admin\EtudiantsArchives::VUES as $k => $l)
      <li class="nav-item"><button class="nav-link {{ $vue === $k ? 'active' : '' }}" wire:click="$set('vue','{{ $k }}')">{{ $l }} <span class="tab-n">{{ $compteurs[$k] }}</span></button></li>
    @endforeach
    <li class="nav-item ms-auto"><a class="btn btn-ghost btn-sm" href="{{ route('admin.etudiants') }}" wire:navigate><i class="fa-solid fa-arrow-left"></i>Étudiants actifs</a></li>
  </ul>
  <div class="filters-row mb-3">
    <label class="search-field flex-grow-1 mb-0" style="min-width:220px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Nom, matricule, e-mail, téléphone…" wire:model.live.debounce.300ms="q"></label>
    <select class="form-select" wire:model.live="formation" aria-label="Formation"><option value="">Toutes les formations</option>@foreach ($formations as $f)<option value="{{ $f->id }}">{{ $f->short_name }}</option>@endforeach</select>
    <select class="form-select" wire:model.live="promotion" aria-label="Session"><option value="">Toutes les sessions</option>@foreach ($promotions as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
  </div>
  <div class="panel tbl" wire:loading.class="wire-loading">
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Étudiant</th><th>Formations</th><th>Session</th><th class="text-end">Reste à payer</th><th>Statut</th><th></th></tr></thead><tbody>
      @forelse ($items as $s)
        <tr>
          <td><div class="d-flex align-items-center gap-2"><x-avatar liste :src="$s->photoUrl()" :name="$s->user->name" /><div><a class="link-plain" href="{{ route('admin.etudiant', $s) }}" wire:navigate>{{ $s->user->name }}</a><div class="small muted mono">{{ $s->matricule }}</div><x-pill class="mt-1" :tone="$s->user->email_verified_at ? 'ok' : 'warn'" title="{{ $s->user->email_verified_at ? 'Compte activé le '.$s->user->email_verified_at->translatedFormat('j M Y à H:i') : 'L\'étudiant n\'a pas encore choisi son mot de passe' }}">{{ $s->user->email_verified_at ? 'Compte activé' : 'En attente d\'activation' }}</x-pill></div></div></td>
          <td>@foreach ($s->formations as $f)<x-fchip :code="$f->code" /> @endforeach</td>
          <td class="small">{{ $s->promotion?->name ?? '—' }}</td>
          <td class="text-end {{ $s->balance() && ! $s->detteGelee() ? 'fw-sb' : 'muted' }}">@if (! $s->balance())Soldé @elseif ($s->detteGelee())Dette gelée<div class="small">{{ fcfa($s->balance()) }} s’il revient</div>@else{{ fcfa($s->balance()) }}@endif</td>
          <td><x-pill :tone="['actif' => 'ok', 'suspendu' => 'bad', 'certifie' => 'info', 'abandon' => 'mute'][$s->status]">{{ \App\Models\Student::STATUSES[$s->status] }}</x-pill></td>
          <td class="table-actions text-nowrap">
            <a class="btn btn-ghost btn-sm" href="{{ route('admin.etudiant', $s) }}" wire:navigate>Fiche</a>
            @if (! $s->user->email_verified_at)
              <button class="btn btn-quiet btn-sm" wire:click="relancer({{ $s->id }})" wire:confirm="Renvoyer le lien d'activation à {{ $s->user->email }} ? Un nouveau lien valable 7 jours sera envoyé." title="Renvoyer le lien d'activation" aria-label="Renvoyer le lien d'activation"><i class="fa-solid fa-paper-plane text-info"></i></button>
            @endif
            @if ($s->status === 'suspendu')
              <button class="btn btn-quiet btn-sm" wire:click="basculerSuspension({{ $s->id }})" wire:confirm="Réactiver le compte de {{ $s->user->name }} ? Il pourra à nouveau se connecter." title="Réactiver le compte" aria-label="Réactiver le compte"><i class="fa-solid fa-circle-play text-success"></i>Réactiver</button>
            @endif
            <button class="btn btn-quiet btn-sm" wire:click="supprimer({{ $s->id }})" wire:confirm="SUPPRIMER DÉFINITIVEMENT {{ $s->user->name }} ({{ $s->matricule }}) ?\nÉchéancier, versements, présences, projets et certificats seront effacés. Cette action est irréversible." title="Supprimer définitivement" aria-label="Supprimer définitivement"><i class="fa-solid fa-trash text-danger"></i></button>
          </td>
        </tr>
      @empty
        <tr><td colspan="6"><x-empty title="Aucun étudiant" text="{{ $vue === 'suspendus' ? 'Les comptes suspendus apparaîtront ici.' : 'Les étudiants certifiés ou en abandon apparaîtront ici. Les formations terminées par la date sont dans l\'onglet « Formations terminées » de la liste Étudiants.' }}" /></td></tr>
      @endforelse
    </tbody></table></div>
  </div>
  <div class="mt-3">{{ $items->links() }}</div>
</div>
