<div>
  <ul class="nav nav-tabs mb-3">
    @foreach (\App\Livewire\Admin\Etudiants::VUES as $k => $l)
      <li class="nav-item"><button class="nav-link {{ $vue === $k ? 'active' : '' }}" wire:click="$set('vue','{{ $k }}')">{{ $l }} <span class="tab-n">{{ $compteurs[$k] }}</span></button></li>
    @endforeach
  </ul>
  <div class="filters-row mb-3">
    <label class="search-field flex-grow-1 mb-0" style="min-width:220px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Nom, matricule, e-mail, téléphone…" wire:model.live.debounce.300ms="q"></label>
    <select class="form-select" wire:model.live="formation" aria-label="Formation"><option value="">Toutes les formations</option>@foreach ($formations as $f)<option value="{{ $f->id }}">{{ $f->short_name }}</option>@endforeach</select>
    <select class="form-select" wire:model.live="promotion" aria-label="Session"><option value="">Toutes les sessions</option>@foreach ($promotions as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
      @if ($vue !== 'terminees')
      <button class="btn btn-ghost" wire:click="envoyerLiensConnexion" wire:confirm="Envoyer le lien de connexion à tous les étudiants correspondant aux filtres affichés ?"><i class="fa-solid fa-paper-plane"></i>Liens de connexion</button>
      @endif
      <a class="btn btn-ghost" href="{{ route('admin.etudiants.archives') }}" wire:navigate><i class="fa-solid fa-box-archive"></i>Archives</a>
      <a class="btn btn-primary" href="{{ route('admin.etudiant.nouveau') }}" wire:navigate><i class="fa-solid fa-user-plus"></i>Inviter un étudiant</a>
</div>
  <div class="panel tbl" wire:loading.class="wire-loading">
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Étudiant</th><th>Certificat</th><th>Formation</th><th class="text-end">Reste à payer</th><th>{{ $vue === 'terminees' ? 'Fin de formation' : 'Statut' }}</th><th></th></tr></thead><tbody>
      @forelse ($items as $s)
        <tr>
          <td><div class="d-flex align-items-center gap-3"><a class="et-photo" href="{{ route('admin.etudiant', $s) }}" wire:navigate tabindex="-1" aria-hidden="true"><x-avatar liste :src="$s->photoUrl()" :name="$s->user->name" />@if ($r = $s->repereEligibilite())<span class="rep rep-{{ $r['etat'] }}" title="{{ $r['libelle'] }}"><i class="fa-solid {{ $r['icone'] }}" aria-hidden="true"></i></span>@endif</a><div><a class="link-plain" href="{{ route('admin.etudiant', $s) }}" wire:navigate>{{ $s->user->name }}</a><div class="small muted mono">{{ $s->matricule }}</div><x-pill class="mt-1" :tone="$s->user->email_verified_at ? 'ok' : 'warn'" title="{{ $s->user->email_verified_at ? 'Compte activé le '.$s->user->email_verified_at->translatedFormat('j M Y à H:i') : 'L\'étudiant n\'a pas encore choisi son mot de passe' }}">{{ $s->user->email_verified_at ? 'Compte activé' : 'En attente d\'activation' }}</x-pill></div></div></td>
          <td><x-eligibilite :s="$s" /><x-rappel-etudiant :s="$s" :faits="$rappels->get($s->matricule)" class="mt-3" /></td>
          <td>@foreach ($s->formations as $f)<x-fchip :code="$f->code" /> @endforeach<div class="small muted mt-1">{{ $s->promotion?->name ?? '—' }}</div></td>
          <td class="text-end {{ $s->balance() ? 'fw-sb' : 'muted' }}">{{ $s->balance() ? fcfa($s->balance()) : 'Soldé' }}</td>
          <td>
            @if ($vue === 'terminees')
              <x-pill tone="mute">{{ $s->accessEndsOn()?->translatedFormat('j M Y') ?: 'Terminée' }}</x-pill>
              <div class="small muted mt-1"><i class="fa-solid fa-lock"></i> Lecture seule</div>
            @else
              <x-pill :tone="['actif' => 'ok', 'suspendu' => 'bad', 'certifie' => 'info', 'abandon' => 'mute'][$s->status]">{{ \App\Models\Student::STATUSES[$s->status] }}</x-pill>
            @endif
          </td>
          <td class="table-actions text-nowrap">
            <a class="btn btn-ghost btn-sm" href="{{ route('admin.etudiant', $s) }}" wire:navigate>Fiche</a>
            @if ($vue !== 'terminees')
              @if (! $s->user->email_verified_at)
                <button class="btn btn-quiet btn-sm" wire:click="relancer({{ $s->id }})" wire:confirm="Renvoyer le lien d'activation à {{ $s->user->email }} ? Un nouveau lien valable 7 jours sera envoyé." title="Renvoyer le lien d'activation" aria-label="Renvoyer le lien d'activation"><i class="fa-solid fa-paper-plane text-info"></i></button>
              @endif
              <button class="btn btn-quiet btn-sm" wire:click="basculerSuspension({{ $s->id }})" wire:confirm="{{ $s->status === 'suspendu' ? 'Réactiver le compte de '.$s->user->name.' ? Il pourra à nouveau se connecter.' : 'Désactiver le compte de '.$s->user->name.' ? Il ne pourra plus se connecter (données conservées).' }}" title="{{ $s->status === 'suspendu' ? 'Réactiver le compte' : 'Désactiver le compte' }}" aria-label="{{ $s->status === 'suspendu' ? 'Réactiver le compte' : 'Désactiver le compte' }}"><i class="fa-solid {{ $s->status === 'suspendu' ? 'fa-circle-play text-success' : 'fa-circle-pause text-warning' }}"></i></button>
              <button class="btn btn-quiet btn-sm" wire:click="supprimer({{ $s->id }})" wire:confirm="SUPPRIMER DÉFINITIVEMENT {{ $s->user->name }} ({{ $s->matricule }}) ?\nÉchéancier, versements, présences, projets et certificats seront effacés. Cette action est irréversible." title="Supprimer définitivement" aria-label="Supprimer définitivement"><i class="fa-solid fa-trash text-danger"></i></button>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="6"><x-empty title="Aucun étudiant" text="{{ $vue === 'terminees' ? 'Les étudiants apparaîtront ici à la fin de leur formation.' : ($vue === 'attente' ? 'Tous les étudiants en cours de formation ont activé leur compte.' : 'Les étudiants apparaissent ici après l\'activation de leur candidature.') }}" /></td></tr>
      @endforelse
    </tbody></table></div>
  </div>
  <div class="mt-3">{{ $items->links() }}</div>
</div>
