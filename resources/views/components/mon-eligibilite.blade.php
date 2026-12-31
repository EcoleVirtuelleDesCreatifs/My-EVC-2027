@props(['s', 'photo' => true])
{{-- Côté étudiant : la même étiquette que l'administration, avec ce qu'il reste à faire et où le faire. --}}
@php($aller = ['Formation soldée' => ['etudiant.paiements', 'Mes paiements'], 'Tous les projets' => ['etudiant.projets', 'Mes projets'], 'Assiduité' => ['etudiant.cours', 'Mes cours'], 'Toutes les séances' => ['etudiant.cours', 'Mes cours'], 'Quiz' => ['etudiant.quiz', 'Mes quiz'], 'RECO' => ['etudiant.reco', 'Mon RECO 60'], 'Stage' => ['etudiant.convention', 'Mon stage']])
@php($suivies = $s->formations->reject(fn ($f) => $s->eligibilite($f)['etat'] === 'ecarte'))
@php($repere = $suivies->isNotEmpty() ? $s->repereEligibilite() : null)
@php($menu = collect(\App\Support\Menu::groups($s->user))->flatMap(fn ($g) => array_column($g[1], 0))->all())
@if ($repere)
<section {{ $attributes->merge(['class' => 'mon-elig '.$repere['etat']]) }} aria-label="Mon éligibilité au certificat">
  @if ($photo)<span class="et-photo"><x-avatar liste :src="$s->photoUrl()" :name="$s->user->name" /><span class="rep rep-{{ $repere['etat'] }}" title="{{ $repere['libelle'] }}"><i class="fa-solid {{ $repere['icone'] }}" aria-hidden="true"></i></span></span>@endif
  <div class="me-corps">
    @foreach ($suivies as $f)
      @php($e = $s->eligibilite($f))
      <div class="me-f">
        <div class="d-flex flex-wrap align-items-center gap-2"><h3>Mon certificat{{ $suivies->count() > 1 ? ' '.$f->short_name : '' }}</h3><x-pill :tone="$e['ton']" :nodot="true" class="tag-test"><i class="fa-solid {{ $e['icone'] }}"></i>{{ $e['libelle'] }}</x-pill></div>
        @if ($e['etat'] === 'certifie')
          <p class="mb-0">Félicitations, votre certificat est enregistré. <a class="link-evc" href="{{ route('etudiant.certificat') }}" wire:navigate>Voir mon certificat</a></p>
        @else
          <div class="elig-bar" role="img" aria-label="{{ $e['ok'] }} conditions remplies sur {{ $e['total'] }}"><i style="width:{{ round($e['ok'] / max(1, $e['total']) * 100) }}%"></i></div>
          <p class="mb-0">{{ $e['etat'] === 'eligible' ? 'Bravo, toutes les conditions sont remplies. Votre dossier attend maintenant la décision du jury.' : $e['ok'].' condition'.($e['ok'] > 1 ? 's' : '').' remplie'.($e['ok'] > 1 ? 's' : '').' sur '.$e['total'] }}</p>
          <div class="ce-cols mt-2">
            @if ($e['manque'])<div><h4>Il vous reste</h4><ul class="elig-l">@foreach ($e['manque'] as $l)
              @php($va = collect($aller)->first(fn ($x, $k) => str_starts_with($l, $k)))
              <li class="non"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i><span>{{ $l }}@if ($va && in_array($va[0], $menu, true))<br><a class="link-evc" href="{{ route($va[0], $va[0] === 'etudiant.convention' ? ['formation' => $f->id] : []) }}" wire:navigate>{{ $va[1] }}</a>@endif</span></li>@endforeach</ul></div>@endif
            @if ($fait = array_keys(array_filter($e['checks'])))<div><h4>Déjà rempli</h4><ul class="elig-l">@foreach ($fait as $l)<li class="ok"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>{{ $l }}</li>@endforeach</ul></div>@endif
          </div>
        @endif
      </div>
    @endforeach
  </div>
</section>
@endif
