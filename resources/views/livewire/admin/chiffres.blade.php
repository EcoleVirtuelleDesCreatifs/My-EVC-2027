@php($n = fn ($v) => number_format($v, 0, ',', ' ')) @php($pl = fn ($v, $mot) => $n($v).' '.$mot.($v > 1 ? 's' : ''))
@php($date = fn ($m, $f) => \Illuminate\Support\Carbon::parse($m.'-01')->translatedFormat($f))
@php($maxMois = max(1, $x['mois']->max(fn ($m) => array_sum($m)))) @php($maxIns = max(1, $x['inscriptionsParMois']->max())) @php($maxPays = max(1, $x['pays']->max()))
@php($record = $x['mois']->map(fn ($m) => array_sum($m))->sortDesc()) @php($autres = $x['mois']->sum('autres') > 0)
<div class="ch-page">
  <section class="ch-hero">
    <div class="ch-hero-t"><p>Depuis décembre 2025</p><strong>{{ $n($x['projets']) }}</strong><h2>projets confiés à nos étudiants</h2><span>{{ $n($x['valides']) }} déjà validés par les formateurs, soit {{ $x['projets'] ? round(100 * $x['valides'] / $x['projets']) : 0 }} %.</span></div>
    <dl><div><dd>{{ $n($x['etudiants']) }}</dd><dt>étudiants inscrits</dt></div><div><dd>{{ $n($x['pays']->count()) }}</dd><dt>pays représentés</dt></div><div><dd>{{ $n($x['certificats']) }}</dd><dt>certificats délivrés</dt></div><div><dd>{{ $n($x['actifs']) }}</dd><dt>en formation aujourd’hui</dt></div></dl>
  </section>

  <section class="ch-carte ch-large">
    <header><div><h2>Projets par mois</h2><p>Mois le plus actif : {{ $date($record->keys()->first(), 'F Y') }}, avec {{ $pl($record->first(), 'projet') }}.</p></div>
      <ul class="ch-legende"><li class="dg">Design graphique</li><li class="cm">Community management</li>@if ($autres)<li class="gia">Autres</li>@endif</ul></header>
    <div class="ch-defile"><ol class="ch-mois">@foreach ($x['mois'] as $m => $v)@php($t = array_sum($v))
      <li tabindex="0" aria-label="{{ $date($m, 'F Y') }} : {{ $t }} projets, {{ $v['DG'] }} en design, {{ $v['CM'] }} en community management"><b>{{ $t }}</b><div class="pile" style="--h:{{ round($t / $maxMois, 4) }}">@if ($v['autres'])<i class="gia" style="flex:{{ $v['autres'] }}"></i>@endif @if ($v['CM'])<i class="cm" style="flex:{{ $v['CM'] }}"></i>@endif @if ($v['DG'])<i class="dg" style="flex:{{ $v['DG'] }}"></i>@endif</div><span>{{ $date($m, 'M') }}@if ($loop->first || str_ends_with($m, '-01'))<br>{{ substr($m, 0, 4) }}@endif</span>
        <div class="bulle" aria-hidden="true"><strong>{{ ucfirst($date($m, 'F Y')) }}</strong><em class="dg">Design <b>{{ $v['DG'] }}</b></em><em class="cm">Community <b>{{ $v['CM'] }}</b></em>@if ($v['autres'])<em class="gia">Autres <b>{{ $v['autres'] }}</b></em>@endif</div></li>@endforeach</ol></div>
    <details><summary>Voir le tableau</summary><div class="table-responsive"><table class="sg-table"><thead><tr><th scope="col">Mois</th><th scope="col">Design</th><th scope="col">Community</th>@if ($autres)<th scope="col">Autres</th>@endif<th scope="col">Total</th></tr></thead><tbody>@foreach ($x['mois'] as $m => $v)<tr><th scope="row">{{ ucfirst($date($m, 'F Y')) }}</th><td>{{ $v['DG'] }}</td><td>{{ $v['CM'] }}</td>@if ($autres)<td>{{ $v['autres'] }}</td>@endif<td><b>{{ array_sum($v) }}</b></td></tr>@endforeach</tbody></table></div></details>
  </section>

  <section class="ch-carte ch-large">
    <header><div><h2>Où en sont les projets</h2><p>Pour chaque formation, la part validée, en cours et pas encore commencée.</p></div><ul class="ch-legende"><li class="e1">Validés</li><li class="e2">En cours ou à revoir</li><li class="e3">À faire</li></ul></header>
    @foreach ($x['formations'] as $f)
      <div class="ch-form"><div class="ch-form-t"><h3><x-fchip :code="$f['code']" /> {{ $f['nom'] }}</h3><span><b>{{ $n($f['etudiants']) }}</b> étudiant{{ $f['etudiants'] > 1 ? 's' : '' }}, <b>{{ $n($f['total']) }}</b> projet{{ $f['total'] > 1 ? 's' : '' }}</span></div>
        @if ($f['total'])@php($ec = $f['encours'] + $f['refuses'])<div class="ch-part" role="img" aria-label="{{ $f['valides'] }} validés, {{ $ec }} en cours ou à revoir, {{ $f['afaire'] }} à faire">@foreach ([['e1', $f['valides']], ['e2', $ec], ['e3', $f['afaire']]] as [$cl, $v])@if ($v)<i class="{{ $cl }}" style="flex:{{ $v }}" title="{{ $n($v) }}">@if ($v / $f['total'] > .07)<b>{{ $n($v) }}</b>@endif</i>@endif @endforeach</div>
        @else<p class="ch-vide">Aucun projet enregistré.</p>@endif</div>
    @endforeach
    <p class="ch-note">Un étudiant qui suit deux formations compte dans chacune. {{ $n($x['anciens']) }} projets viennent de l’ancienne plateforme.</p>
  </section>

  <section class="ch-carte"><header><div><h2>D’où viennent nos étudiants</h2><p>Pays de résidence ou nationalité.</p></div></header>
    <ul class="ch-barres">@foreach ($x['pays'] as $p => $v)<li><span>{{ $p }}</span><i><u style="width:{{ max(1.5, round(100 * $v / $maxPays, 1)) }}%"></u></i><b>{{ $v }}</b></li>@endforeach</ul></section>

  <section class="ch-carte"><header><div><h2>Admissions</h2><p>{{ $pl($x['preinscriptions'], 'préinscription') }} depuis décembre 2025.</p></div></header>
    <div class="ch-defile"><ol class="ch-mois simple">@foreach ($x['inscriptionsParMois'] as $m => $v)<li tabindex="0" aria-label="{{ $date($m, 'F Y') }} : {{ $v }} préinscriptions"><b>{{ $v }}</b><div class="pile" style="--h:{{ round($v / $maxIns, 4) }}"><i class="un" style="flex:1"></i></div><span>{{ mb_substr($date($m, 'M'), 0, 4) }}</span></li>@endforeach</ol></div>
    <ul class="ch-lignes">
      <li><span>Devenues étudiants ou premier versement fait</span><b>{{ $n($x['inscrits']) }}</b></li>
      <li>@can('admin.messages')<a href="{{ route('admin.contacts', ['groupe' => 'candidats']) }}" wire:navigate>Sans compte, à relancer</a>@else<span>Sans compte, à relancer</span>@endcan<b>{{ $n($x['sansCompte']) }}</b></li>
      <li>@can('admin.messages')<a href="{{ route('admin.contacts') }}" wire:navigate>Demandes de programme</a>@else<span>Demandes de programme</span>@endcan<b>{{ $n($x['programmes']) }}</b></li>
      <li>@can('admin.messages')<a href="{{ route('admin.contacts', ['groupe' => 'newsletter']) }}" wire:navigate>Abonnés aux actualités</a>@else<span>Abonnés aux actualités</span>@endcan<b>{{ $n($x['abonnes']) }}</b></li></ul></section>

  <section class="ch-carte"><header><div><h2>Certificats délivrés</h2><p>D’après le registre officiel.</p></div></header>
    @if ($x['certificats'])<ul class="ch-barres">@foreach ($x['certificatsParFormation'] as $f => $v)<li><span>{{ $f }}</span><i><u style="width:{{ round(100 * $v / $x['certificatsParFormation']->max(), 1) }}%"></u></i><b>{{ $v }}</b></li>@endforeach</ul>@else<p class="ch-vide">Aucun certificat lu dans le registre pour le moment.</p>@endif</section>

  <section class="ch-carte"><header><div><h2>La vie sur MY EVC</h2><p>Depuis l’ouverture de la nouvelle plateforme.</p></div></header>
    <ul class="ch-lignes">@foreach (['Séances tenues' => 'seances', 'Quiz passés' => 'quiz', 'Parcours RECO 60' => 'reco', 'Vidéos de la Web TV' => 'videos', 'Offres trouvées par le Radar Job' => 'offres', 'Livres vendus' => 'livres', 'Articles publiés' => 'articles', 'Lecteurs des actualités' => 'lecteurs'] as $l => $k)<li><span>{{ $l }}</span><b>{{ $n($x[$k]) }}</b></li>@endforeach</ul></section>

  <p class="ch-note ch-large">Chiffres recalculés toutes les dix minutes. Un même travail enregistré deux fois sur l’ancienne plateforme n’est compté qu’une fois.</p>
</div>
