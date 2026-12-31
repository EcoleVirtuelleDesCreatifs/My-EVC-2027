@props(['x'])
{{-- Tableau de bord : ancienne plateforme et MY EVC réunies. --}}
@php($n = fn ($v) => number_format($v, 0, ',', ' ')) @php($max = max(1, $x['formations']->max('total')))
<section class="sg-bloc">
  <div class="sg-tete"><h2>L’EVC en chiffres</h2><p>Depuis décembre 2025, ancienne plateforme et MY EVC réunies</p></div>
  <dl class="sg-grands">
    <div><dd>{{ $n($x['projets']) }}</dd><dt>projets d’étudiants</dt></div>
    <div><dd>{{ $n($x['etudiants']) }}</dd><dt>étudiants inscrits</dt></div>
    <div><dd>{{ $n($x['pays']->count()) }}</dd><dt>pays représentés</dt></div>
    <div><dd>{{ $n($x['certificats']) }}</dd><dt>certificats délivrés</dt></div>
  </dl>
  <div class="sg-corps">
    <div><h3>Projets par formation</h3>
      <div class="table-responsive"><table class="sg-table"><thead><tr><th scope="col">Formation</th><th scope="col">Étudiants</th><th scope="col">Validés</th><th scope="col">En cours ou à revoir</th><th scope="col">À faire</th><th scope="col">Total</th></tr></thead><tbody>
        @foreach ($x['formations'] as $f)<tr><th scope="row"><span>{{ $f['nom'] }}</span><i style="width:{{ round(100 * $f['total'] / $max, 1) }}%"></i></th><td>{{ $n($f['etudiants']) }}</td><td>{{ $n($f['valides']) }}</td><td>{{ $n($f['encours'] + $f['refuses']) }}</td><td>{{ $n($f['afaire']) }}</td><td><b>{{ $n($f['total']) }}</b></td></tr>@endforeach
      </tbody></table></div>
      <p class="sg-note">Un étudiant qui suit deux formations compte dans chacune. {{ $n($x['anciens']) }} projets viennent de l’ancienne plateforme.</p></div>
    <div><h3>Pays des étudiants</h3>
      <ul class="sg-pays">@foreach ($x['pays'] as $pays => $nb)<li>{{ $pays }} <b>{{ $nb }}</b></li>@endforeach</ul>
      <h3 class="mt-4">Aussi</h3>
      <ul class="sg-aussi">
        <li><b>{{ $n($x['actifs']) }}</b> étudiants en cours de formation</li>
        @can('admin.candidatures')<li><b>{{ $n($x['preinscriptions']) }}</b> <a href="{{ route('admin.candidatures', ['etape' => 'toutes']) }}" wire:navigate>préinscriptions reçues</a></li>@else<li><b>{{ $n($x['preinscriptions']) }}</b> préinscriptions reçues</li>@endcan
        @can('admin.messages')<li><b>{{ $n($x['programmes']) }}</b> <a href="{{ route('admin.contacts') }}" wire:navigate>demandes de programme</a></li><li><b>{{ $n($x['abonnes']) }}</b> <a href="{{ route('admin.contacts', ['groupe' => 'newsletter']) }}" wire:navigate>abonnés aux actualités</a></li>@endcan
        <li><b>{{ $n($x['seances']) }}</b> séances tenues sur MY EVC</li><li><b>{{ $n($x['reco']) }}</b> parcours RECO 60</li></ul></div>
  </div>
</section>
