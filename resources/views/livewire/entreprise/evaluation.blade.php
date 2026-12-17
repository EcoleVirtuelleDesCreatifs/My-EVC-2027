<div class="stack">
  @if (! $p && $passes->isEmpty())
    <x-panel><x-empty title="Personne à noter pour le moment" text="Vous pourrez noter votre étudiant dès qu'il vous sera attribué." /></x-panel>
  @endif
  @if ($p)
    @php($final = $p->status === 'rendu')
    @if ($final && $p->manager_confirmed_at)
      <div class="alert-strip as-ok"><i class="fa-solid fa-circle-check"></i><span>Votre évaluation finale de {{ $p->student->user->name }} est transmise à l'EVC. Merci !</span></div>
      @include('livewire.partials.reco-bilans')
    @else
      <x-panel :title="$final ? 'Évaluation finale' : 'Bilan de mi-parcours'" :sub="$p->student->user->name.' · jour '.$p->day().' sur 60'">
        <p class="muted">{{ $final ? 'Cette note compte pour le certificat de votre étudiant. Elle n\'est plus modifiable après l\'envoi.' : 'Aidez votre étudiant à progresser. Vous pouvez modifier ce bilan jusqu\'au rapport final.' }}</p>
        @if ($final && $p->report_path)<a class="file-chip mb-3" href="{{ route('fichier.reco.rapport', $p) }}"><i class="fa-solid fa-file-arrow-down"></i>Lire le rapport : {{ $p->report_name }}</a>@endif
        <div class="small muted mb-2">{{ $p->tasksDone() }} tâche(s) confirmée(s) sur {{ $p->tasks->count() }} · {{ $p->daysPresent() }} jour(s) de présence</div>
        @foreach (\App\Models\RecoReview::CRITERES as $k => [$l, $aide])
          <div class="reco-crit"><div><b>{{ $l }}</b><div class="small muted">{{ $aide }}</div>@error('notes.'.$k)<div class="small text-danger">{{ $message }}</div>@enderror</div><x-etoiles-choix :champ="'notes.'.$k" :valeur="$notes[$k] ?? 0" :libelle="$l" /></div>
        @endforeach
        @if (min($notes) > 0)<p class="mt-3 mb-0">Note : <b>{{ rtrim(rtrim(number_format(\App\Models\RecoReview::surVingt($notes), 1, ',', ''), '0'), ',') }} / 20</b></p>@endif
        <label class="form-label mt-3" for="ev-c">Commentaire</label><textarea id="ev-c" rows="4" class="form-control @error('commentaire') is-invalid @enderror" wire:model="commentaire" placeholder="Points forts, points à améliorer, résultats obtenus…"></textarea>@error('commentaire')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <button class="btn btn-primary mt-3" wire:click="enregistrer" wire:loading.attr="disabled" wire:target="enregistrer" @if ($final) wire:confirm="Transmettre cette évaluation finale ? Elle ne sera plus modifiable." @endif>{{ $final ? 'Transmettre l\'évaluation finale' : 'Enregistrer le bilan' }}</button>
      </x-panel>
      @if ($final)@include('livewire.partials.reco-bilans')@endif
    @endif
  @endif
  @if ($passes->isNotEmpty())
    <x-panel title="Anciens étudiants" :p0="true">@foreach ($passes as $x)<div class="row-item"><x-avatar :name="$x->student->user->name" /><div class="ri-main"><div class="ri-t">{{ $x->student->user->name }}</div><div class="ri-s">Depuis le {{ $x->started_on->translatedFormat('j F Y') }} · {{ $x->statusLabel() }}</div></div><b>{{ $x->bilan('final')?->note() ?? '—' }}</b></div>@endforeach</x-panel>
  @endif
</div>
