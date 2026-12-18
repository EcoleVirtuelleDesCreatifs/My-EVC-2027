{{-- Rapport final, suivi de sa validation et bilans du responsable. --}}
@php($suivi = collect([
  ['Vous rendez le rapport', 'PDF, Word ou PowerPoint', $p->submitted_at],
  $co ? [($co->manager_name ?: 'Votre responsable').' vous évalue', 'Note et commentaire sur vos 60 jours', $p->manager_confirmed_at] : null,
  ['L\'EVC valide', 'Appréciation finale', $p->evaluated_at],
])->filter()->values())
<div class="rk-grille">
  <div class="stack">
    @if ($p->status === 'evalue')
      <x-panel title="Évaluation finale"><p class="rk-app">{{ $p->appreciation }}</p><p class="small muted">Par {{ $p->evaluator?->name }}, le {{ $p->evaluated_at?->translatedFormat('j F Y') }}</p><x-texte :v="$p->evaluation" /></x-panel>
    @endif
    <x-panel title="Rapport final">
      @if ($p->report_path)
        <p class="muted">Rendu le {{ $p->submitted_at?->translatedFormat('j F Y') }}.</p>
        <a class="file-chip" href="{{ route('fichier.reco.rapport', $p) }}"><i class="fa-solid fa-file-arrow-down"></i>{{ $p->report_name }}</a>
      @elseif ($actif)
        <p>À rendre à la fin des 60 jours, pour le <b>{{ $p->endsOn()->translatedFormat('j F Y') }}</b>. Il doit contenir :</p>
        <ul><li>un bilan chiffré de vos actions ;</li><li>les difficultés rencontrées ;</li><li>vos recommandations pour l'entreprise.</li></ul>
        <form wire:submit="rendreRapport">
          <label class="form-label" for="rk-rapport">Votre fichier <span class="small muted">(PDF, Word ou PowerPoint, 20 Mo maximum)</span></label>
          <input id="rk-rapport" type="file" class="form-control @error('rapport') is-invalid @enderror" wire:model="rapport" accept=".pdf,.doc,.docx,.ppt,.pptx">
          @error('rapport')<div class="invalid-feedback">{{ $message }}</div>@enderror
          <div class="small muted mt-1" wire:loading wire:target="rapport" role="status">Envoi du fichier…</div>
          <button class="btn btn-primary mt-3" type="submit" @disabled(! $rapport) wire:loading.attr="disabled" wire:target="rendreRapport,rapport" wire:confirm="Rendre le rapport final ? Le RECO 60 ne sera plus modifiable."><i class="fa-solid fa-cloud-arrow-up"></i>Rendre le rapport final</button>
          <p class="small muted mt-2 mb-0">Une fois le rapport rendu, les tâches et le journal ne sont plus modifiables.</p>
        </form>
      @else<p class="muted mb-0">Aucun rapport déposé.</p>@endif
    </x-panel>
    @include('livewire.partials.reco-bilans')
  </div>
  <x-panel title="Après le rapport">
    <ol class="reco-steps">@foreach ($suivi as $i => [$t, $d, $le])<li class="{{ $le ? 'done' : '' }}"><span class="rs-n">@if ($le)<i class="fa-solid fa-check"></i>@else{{ $i + 1 }}@endif</span><div><b class="small">{{ $t }}</b><div class="small muted">{{ $le ? 'Fait le '.$le->translatedFormat('j F') : $d }}</div></div></li>@endforeach</ol>
  </x-panel>
</div>
