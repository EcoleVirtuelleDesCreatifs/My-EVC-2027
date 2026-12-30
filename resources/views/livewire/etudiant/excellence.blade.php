@php($ro = $s->isReadOnly())
<div class="stack" @if ($passages->contains(fn ($p) => $p->status === 'convoque' && $p->starts_at->isToday()) || $membres->contains(fn ($m) => in_array($m->groupe->status, ['depose', 'jury'], true))) wire:poll.30s.visible @endif>
  @foreach ($bilans as $b)
    <x-panel :title="'Ma certification · '.$b['f']->short_name" sub="8 conditions, toutes obligatoires">
      @include('livewire.gestion._conditions', ['b' => $b])
      @if ($b['dossier']?->plan)<div class="alert-strip as-info mt-3"><i class="fa-solid fa-list-check"></i><span class="exc-pre"><b class="at">Votre plan d’action</b>{{ $b['dossier']->plan }}</span></div>@endif
      @if ($b['dossier']?->decision && $b['dossier']->motif)<div class="alert-strip as-warn mt-3"><i class="fa-solid fa-gavel"></i><span class="exc-pre"><b class="at">Décision : {{ \App\Support\Excellence::DECISIONS[$b['dossier']->decision][0] }}</b>{{ $b['dossier']->motif }}</span></div>@endif
    </x-panel>
  @endforeach

  @foreach ($passages as $p)
    @php([$sl, $st] = \App\Models\StudioIntensif::STATUSES[$p->status])
    <x-panel title="Studio Intensif" sub="Seul, face à un brief, écran partagé" wire:key="p{{ $p->id }}">
      <x-slot:tools><x-pill :tone="$p->note() !== null && $p->note() < 70 ? 'bad' : $st">{{ $p->note() !== null ? $p->note().'/100' : $sl }}</x-pill></x-slot:tools>
      <p class="exc-big">{{ ucfirst($p->starts_at->translatedFormat('l j F Y à H\hi')) }}</p>@if ($p->lieu)<p>Lieu ou lien : @if (str_starts_with($p->lieu, 'https://'))<a href="{{ $p->lieu }}" target="_blank" rel="noopener noreferrer">{{ $p->lieu }}</a>@else{{ $p->lieu }}@endif</p>@endif
      @if ($p->status === 'evalue')
        <div class="exc-notes">@foreach (\App\Support\Excellence::INTENSIF as $k => [$l, $m])<div><span>{{ $l }}</span><x-bar :pct="$p->notes[$k] / $m * 100" /><b>{{ $p->notes[$k] }}/{{ $m }}</b></div>@endforeach</div>
        @if ($p->retour)<p class="exc-pre mt-3 mb-0">{{ $p->retour }}</p>@endif
      @else
        <div class="exc-time" role="img" aria-label="Déroulé de 2 h 30 : entretien 20 minutes, brief 10, face à l’écran 90, retour 15, débrief 15">@foreach (\App\Support\Excellence::DEROULE as $l => $m)<span style="flex:{{ $m }} 1 0"><b>{{ $m }}</b><small>{{ $l }}</small></span>@endforeach</div>
        @if ($p->briefVisible() && $p->brief)<div class="alert-strip as-info mt-3"><i class="fa-solid fa-file-lines"></i><span class="exc-pre"><b class="at">Votre brief</b>{{ $p->brief }}</span></div>@elseif ($p->status === 'convoque')<p class="small muted mt-3 mb-0">Le brief s’affiche ici le jour même, après l’entretien.</p>@endif
        @if ($p->status === 'report_demande')<p class="mt-3 mb-0">Votre demande de report est à l’étude.</p>@elseif ($p->peutDemanderReport() && ! $ro)<button class="btn btn-ghost btn-sm mt-3" wire:click="ouvrirReport({{ $p->id }})">Demander un report (un seul possible)</button>@endif
      @endif
    </x-panel>
  @endforeach

  @foreach ($membres as $m)
    @php($g = $m->groupe)
    @php([$sl, $st] = \App\Models\StudioGroupe::STATUSES[$g->status])
    <x-panel :title="'Studio Creative · '.$g->nom" wire:key="m{{ $m->id }}">
      <x-slot:tools><x-pill :tone="$m->note() !== null ? ($m->valide() ? 'ok' : 'bad') : ($g->enRetard() ? 'bad' : $st)">{{ $m->note() !== null ? str_replace('.', ',', $m->note()).'/100' : ($g->enRetard() ? 'En retard' : $sl) }}</x-pill></x-slot:tools>
      <ol class="cv-steps mb-4" aria-label="Parcours du projet">@foreach ($g->parcours() as $i => [$l, $sub, $etat])<li class="is-{{ $etat }}" @if (in_array($etat, ['now', 'bad'])) aria-current="step" @endif><span class="cv-dot">@if ($etat === 'done')<i class="fa-solid fa-check"></i>@elseif ($etat === 'bad')<i class="fa-solid fa-exclamation"></i>@else{{ $i + 1 }}@endif</span><span class="cv-txt"><b>{{ $l }}</b><small>{{ $sub }}</small></span></li>@endforeach</ol>
      <p class="exc-big">{{ $g->projet ?: 'Le projet sera précisé par l’équipe' }}</p>
      @if ($g->due_on && $g->status !== 'evalue')<p>Dépôt attendu le {{ $g->due_on->translatedFormat('j F Y') }}</p>@endif
      @if ($g->brief)<p class="exc-pre">{{ $g->brief }}</p>@endif
      <p class="mb-3"><b>Votre groupe :</b> {{ $g->membres->map(fn ($x) => $x->student->user->name)->implode(', ') }}</p>
      @if ($g->status === 'a_corriger')<div class="alert-strip as-warn mb-3"><i class="fa-solid fa-pen"></i><span class="exc-pre"><b class="at">À corriger</b>{{ $g->retour }}</span></div>@endif
      @if ($g->status === 'evalue')<p>Projet {{ $g->noteProjet() }}/100 (60 %), part personnelle {{ $m->note_perso }}/100 (40 %).</p>@if ($g->avis)<p class="exc-pre">{{ $g->avis }}</p>@endif @if ($g->presentable())<x-pill tone="ok">Votre projet peut être présenté au public</x-pill>@endif @endif
      <div class="d-flex flex-wrap gap-2">
        @if (in_array($g->status, \App\Models\StudioGroupe::DEPOT, true) && ! $ro)<button class="btn btn-primary btn-sm" wire:click="ouvrirDepot({{ $g->id }})"><i class="fa-solid fa-upload"></i>{{ $g->status === 'ouvert' ? 'Déposer le projet' : 'Compléter le dépôt' }}</button>@endif
        @if ($g->path)<a class="btn btn-ghost btn-sm" href="{{ route('fichier.studio', $g) }}"><i class="fa-solid fa-download"></i>{{ \Illuminate\Support\Str::limit($g->original_name, 40) }}</a>@endif
      </div>
    </x-panel>
  @endforeach

  @if ($depot)
    <x-modal title="Déposer le projet" icon="fa-upload">
      <label class="form-label" for="xf">Fichier</label><input class="form-control @error('fichier') is-invalid @enderror" type="file" id="xf" wire:model="fichier">@error('fichier')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">20 Mo au maximum : PDF, ZIP, image, PowerPoint, Word ou MP4.</div>
      <label class="form-label mt-3" for="xl">Ou un lien</label><input class="form-control @error('lien') is-invalid @enderror" type="url" id="xl" wire:model="lien" placeholder="https://">@error('lien')<div class="invalid-feedback">{{ $message }}</div>@enderror
      <label class="form-label mt-3" for="xp">Ma part exacte dans le projet</label><textarea class="form-control @error('part') is-invalid @enderror" id="xp" rows="4" wire:model="part"></textarea>@error('part')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">Elle compte pour 40 % de votre note. Chaque membre du groupe remplit la sienne.</div>
      <label class="form-label mt-3" for="xm">Argumentation du groupe</label><textarea class="form-control" id="xm" rows="3" wire:model="message"></textarea>
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="deposer" wire:loading.attr="disabled" wire:target="fichier,deposer">Déposer</button></x-slot:footer>
    </x-modal>
  @endif
  @if ($report)
    <x-modal title="Demander un report" icon="fa-calendar-xmark"><p>Un seul report est possible, sur motif sérieux.</p>
      <label class="form-label" for="xr">Votre motif</label><textarea class="form-control @error('motif') is-invalid @enderror" id="xr" rows="4" wire:model="motif"></textarea>@error('motif')<div class="invalid-feedback">{{ $message }}</div>@enderror
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="demanderReport">Envoyer la demande</button></x-slot:footer></x-modal>
  @endif
</div>
