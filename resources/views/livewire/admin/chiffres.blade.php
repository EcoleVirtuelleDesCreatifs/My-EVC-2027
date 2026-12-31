@php($n = fn ($v) => number_format($v, 0, ',', ' ')) @php($pl = fn ($v, $mot) => $n($v).' '.$mot.($v > 1 ? 's' : ''))
@php($date = fn ($m, $f) => \Illuminate\Support\Carbon::parse($m.'-01')->translatedFormat($f))
@php($maxMois = max(1, $p['courbe']->max(fn ($m) => array_sum($m)))) @php($autres = $p['courbe']->sum('autres') > 0)
@php($tout = $p['cle'] === 'tout') @php($dedans = fn ($m) => $tout || ($m >= $p['de'] && $m <= $p['a']))
@php($estAnnee = ! $tout && strlen($p['cle']) === 4) @php($estMois = strlen($p['cle']) === 7)
<div class="ch-page">
  <section class="ch-hero">
    <div class="ch-hero-t"><p>De {{ $e['depuis'] }} à aujourd’hui</p><strong>{{ $n($e['apprenants']) }}</strong><h2>apprenants formés par l’EVC</h2><span>{{ $e['pays'] }} pays représentés sur {{ count($e['continents']) }} continents.</span></div>
    <dl><div><dd>{{ $n($e['projets']) }}</dd><dt>projets enregistrés</dt></div><div><dd>{{ $n($x['valides']) }}</dd><dt>projets validés</dt></div><div><dd>{{ $n($e['certificats']) }}</dd><dt>certificats délivrés</dt></div><div><dd>{{ $n($x['actifs']) }}</dd><dt>en formation aujourd’hui</dt></div></dl>
  </section>

  <nav class="ch-periode" aria-label="Choisir la période">
    <div class="ch-choix">@foreach (['tout' => 'Depuis '.$e['depuis'], '6m' => '6 mois', '3m' => '3 mois'] as $c => $l)<button type="button" wire:click="choisir('{{ $c }}')" aria-pressed="{{ $p['cle'] === $c ? 'true' : 'false' }}">{{ $l }}</button>@endforeach</div>
    <label @class(['actif' => $estAnnee])><span>Par année</span><select wire:change="choisir($event.target.value)" wire:key="a-{{ $p['cle'] }}"><option value="tout" @selected(! $estAnnee)>Choisir</option>@foreach (array_keys($annees) as $a)<option value="{{ $a }}" @selected($p['cle'] === (string) $a)>{{ $a }}</option>@endforeach</select></label>
    <label @class(['actif' => $estMois])><span>Par mois</span><select wire:change="choisir($event.target.value)" wire:key="m-{{ $p['cle'] }}"><option value="tout" @selected(! $estMois)>Choisir</option>@foreach ($moisConnus as $m)<option value="{{ $m }}" @selected($p['cle'] === $m)>{{ ucfirst($date($m, 'F Y')) }}</option>@endforeach</select></label>
  </nav>

  <section class="ch-carte ch-large" wire:loading.class="ch-attente" wire:target="choisir">
    <header><div><h2>{{ $p['libelle'] }}</h2><p>@if ($tout)Projets et préinscriptions enregistrés à partir de décembre 2025. Les années d’avant sont dans « Année par année ».@elseif ($p['avant'])Comparé à la période précédente de même durée.@else{{ $p['projets'] + $p['etudiants'] + $p['preinscriptions'] ? 'Chiffres enregistrés sur cette période.' : 'Aucune donnée détaillée n’est enregistrée sur cette période.' }}@endif</p></div></header>
    <dl class="ch-kpi">@foreach (['projets' => 'projets', 'valides' => 'projets validés', 'etudiants' => $tout ? 'étudiants dans les dossiers' : 'nouveaux étudiants', 'preinscriptions' => 'préinscriptions', 'certificats' => 'certificats délivrés'] as $k => $l)
      <div><dd>{{ $n($p[$k]) }}</dd><dt>{{ $l }}</dt>@if ($p['avant'])@php($d = $p[$k] - $p['avant'][$k])<small @class(['plus' => $d > 0, 'moins' => $d < 0])>{{ $d > 0 ? '+' : ($d < 0 ? '−' : '') }}{{ $d ? $n(abs($d)) : 'Stable' }} <span>({{ $n($p['avant'][$k]) }} avant)</span></small>@endif</div>@endforeach
      @if ($p['formations']->count())<div><dd>{{ $p['formations']->count() }}</dd><dt>formation{{ $p['formations']->count() > 1 ? 's' : '' }} suivie{{ $p['formations']->count() > 1 ? 's' : '' }}</dt></div>@endif</dl>
  </section>

  <section class="ch-carte ch-large">
    <header><div><h2>Projets par mois</h2><p>@if ($tout || $estAnnee)Chaque barre est un mois. Cliquez dessus pour voir son détail.@else La période choisie est en couleur pleine. Cliquez sur un mois pour le voir.@endif</p></div>
      <ul class="ch-legende"><li class="dg">Design graphique</li><li class="cm">Community management</li>@if ($autres)<li class="gia">Autres</li>@endif</ul></header>
    <div class="ch-defile"><ol class="ch-mois" style="min-width:{{ max(300, $p['courbe']->count() * 50) }}px">@foreach ($p['courbe'] as $m => $v)@php($t = array_sum($v))
      <li @class(['hors' => ! $dedans($m)]) wire:key="b-{{ $m }}"><b>{{ $t }}</b><div class="pile" style="--h:{{ round($t / $maxMois, 4) }}">@if ($v['autres'])<i class="gia" style="flex:{{ $v['autres'] }}"></i>@endif @if ($v['CM'])<i class="cm" style="flex:{{ $v['CM'] }}"></i>@endif @if ($v['DG'])<i class="dg" style="flex:{{ $v['DG'] }}"></i>@endif</div><span>{{ $date($m, 'M') }}@if ($loop->first || str_ends_with($m, '-01'))<br>{{ substr($m, 0, 4) }}@endif</span>
        <button type="button" class="stretched-link" wire:click="choisir('{{ $m }}')" aria-label="{{ ucfirst($date($m, 'F Y')) }} : {{ $t }} projets, {{ $v['DG'] }} en design, {{ $v['CM'] }} en community management"></button>
        <div class="bulle" aria-hidden="true"><strong>{{ ucfirst($date($m, 'F Y')) }}</strong><em class="dg">Design <b>{{ $v['DG'] }}</b></em><em class="cm">Community <b>{{ $v['CM'] }}</b></em>@if ($v['autres'])<em class="gia">Autres <b>{{ $v['autres'] }}</b></em>@endif</div></li>@endforeach</ol></div>
  </section>

  <section class="ch-carte ch-large">
    <header><div><h2>Année par année</h2><p>Cliquez sur une année pour en voir le détail.</p></div><button type="button" class="btn btn-ghost" wire:click="completer"><i class="fa-solid fa-pen"></i>Compléter les années</button></header>
    <div class="table-responsive"><table class="sg-table"><thead><tr><th scope="col">Année</th><th scope="col">Apprenants</th><th scope="col">Projets enregistrés</th><th scope="col">Préinscriptions</th><th scope="col">Certificats</th></tr></thead>
      <tbody>@foreach ($annees as $a => $v)<tr @class(['choisie' => $p['cle'] === (string) $a])><th scope="row"><button type="button" class="ch-lien" wire:click="choisir('{{ $a }}')">{{ $a }}</button></th>@foreach (['apprenants', 'projets', 'preinscriptions', 'certificats'] as $k)<td>@if ($v[$k] !== null){{ $n($v[$k]) }}@elseif ($a > (int) substr(config('historique.debut'), 0, 4))0 @else<span class="ch-manque">{{ in_array($k, ['preinscriptions', 'projets'], true) ? 'Non suivi' : 'À compléter' }}</span>@endif</td>@endforeach</tr>@endforeach</tbody>
      <tfoot><tr><th scope="row">Total</th>@foreach (['apprenants', 'projets', 'preinscriptions', 'certificats'] as $k)<td>{{ $n(collect($annees)->sum($k)) }}</td>@endforeach</tr></tfoot></table></div>
    @php($classes = collect($annees)->sum('apprenants'))
    @if ($e['apprenants'] > $classes)<p class="ch-note">{{ $n($e['apprenants'] - $classes) }} apprenants sur {{ $n($e['apprenants']) }} ne sont pas encore rattachés à une année.</p>@endif
  </section>

  <section class="ch-carte ch-large">
    <header><div><h2>Formations</h2><p>{{ $p['libelle'] }} : étudiants inscrits et avancement des projets.</p></div><ul class="ch-legende"><li class="e1">Validés</li><li class="e2">En cours ou à revoir</li><li class="e3">À faire</li></ul></header>
    @forelse ($p['formations'] as $f)
      <div class="ch-form" wire:key="f-{{ $f['code'] }}"><div class="ch-form-t"><h3><x-fchip :code="$f['code']" /> {{ $f['nom'] }}</h3><span><b>{{ $n($f['etudiants']) }}</b> étudiant{{ $f['etudiants'] > 1 ? 's' : '' }}, <b>{{ $n($f['total']) }}</b> projet{{ $f['total'] > 1 ? 's' : '' }}</span></div>
        @if ($f['total'])<div class="ch-part" role="img" aria-label="{{ $f['valides'] }} validés, {{ $f['encours'] }} en cours ou à revoir, {{ $f['afaire'] }} à faire">@foreach ([['e1', $f['valides']], ['e2', $f['encours']], ['e3', $f['afaire']]] as [$cl, $v])@if ($v)<i class="{{ $cl }}" style="flex:{{ $v }}" title="{{ $n($v) }}">@if ($v / $f['total'] > .07)<b>{{ $n($v) }}</b>@endif</i>@endif @endforeach</div>
        @else<p class="ch-vide">Aucun projet enregistré.</p>@endif</div>
    @empty<p class="ch-vide">Aucune formation suivie enregistrée sur cette période.</p>@endforelse
    <p class="ch-note">Un étudiant qui suit deux formations compte dans chacune.</p>
  </section>

  @if ($tout)
  <section class="ch-carte ch-large"><header><div><h2>{{ $e['pays'] }} pays, {{ count($e['continents']) }} continents</h2><p>Le nombre indique les étudiants retrouvés dans les dossiers depuis 2025.</p></div></header>
    <div class="ch-continents">@foreach ($e['continents'] as $c => $liste)<div><h3>{{ $c }} <small>{{ count($liste) }} pays</small></h3><ul>@foreach ($liste as $nomPays)<li>{{ $nomPays }}@if ($x['pays'][$nomPays] ?? 0) <b>{{ $x['pays'][$nomPays] }}</b>@endif</li>@endforeach</ul></div>@endforeach</div></section>
  @else
  <section class="ch-carte"><header><div><h2>D’où viennent les nouveaux étudiants</h2><p>Pays de résidence ou nationalité.</p></div></header>
    @if ($p['pays']->count())<ul class="ch-barres">@foreach ($p['pays'] as $k => $v)<li><span>{{ $k }}</span><i><u style="width:{{ max(1.5, round(100 * $v / $p['pays']->max(), 1)) }}%"></u></i><b>{{ $v }}</b></li>@endforeach</ul>@else<p class="ch-vide">Aucun nouvel étudiant enregistré sur cette période.</p>@endif</section>
  @endif

  <section class="ch-carte"><header><div><h2>Certificats délivrés</h2><p>Par formation, d’après le registre officiel.</p></div></header>
    @php($sansFiche = $p['certificats'] - $p['certificatsParFormation']->sum())
    @if ($p['certificatsParFormation']->count())<ul class="ch-barres">@foreach ($p['certificatsParFormation'] as $f => $v)<li><span>{{ $f }}</span><i><u style="width:{{ round(100 * $v / $p['certificatsParFormation']->max(), 1) }}%"></u></i><b>{{ $v }}</b></li>@endforeach</ul>@else<p class="ch-vide">{{ $sansFiche > 0 ? 'Aucun certificat de cette période n’est dans le registre.' : 'Aucun certificat délivré sur cette période.' }}</p>@endif
    @if ($sansFiche > 0)<p class="ch-note">{{ $n($sansFiche) }} certificat{{ $sansFiche > 1 ? 's' : '' }} de plus dans le bilan des années, sans fiche dans le registre.</p>@endif</section>

  <section @class(['ch-carte', 'ch-large' => ! $tout])><header><div><h2>La vie sur MY EVC</h2><p>{{ $tout ? 'Depuis l’ouverture de la nouvelle plateforme.' : $p['libelle'].'.' }}</p></div></header>
    <ul class="ch-lignes">@foreach (['Séances tenues' => 'seances', 'Quiz passés' => 'quiz', 'Parcours RECO 60' => 'reco', 'Vidéos de la Web TV' => 'videos', 'Offres trouvées par le Radar Job' => 'offres', 'Livres vendus' => 'livres', 'Articles publiés' => 'articles'] as $l => $k)<li><span>{{ $l }}</span><b>{{ $n($p[$k]) }}</b></li>@endforeach
    @if ($tout)<li><span>Lecteurs des actualités</span><b>{{ $n($x['lecteurs']) }}</b></li>@endif</ul></section>

  @if ($tout)
  <section class="ch-carte ch-large"><header><div><h2>À relancer aujourd’hui</h2></div></header>
    <ul class="ch-lignes">@foreach ([['Préinscrits sans compte', $x['sansCompte'], 'candidats'], ['Demandes de programme', $x['programmes'], null], ['Abonnés aux actualités', $x['abonnes'], 'newsletter']] as [$l, $v, $g])
      <li>@can('admin.messages')<a href="{{ route('admin.contacts', array_filter(['groupe' => $g])) }}" wire:navigate>{{ $l }}</a>@else<span>{{ $l }}</span>@endcan<b>{{ $n($v) }}</b></li>@endforeach</ul></section>
  @endif

  <p class="ch-note ch-large">Chiffres recalculés toutes les dix minutes. {{ $n($x['anciens']) }} projets viennent de l’ancienne plateforme ; un même travail enregistré deux fois n’est compté qu’une fois.</p>

  @if ($saisie !== null)
    <x-modal title="Compléter les années" icon="fa-pen" size="modal-lg">
      <p>Écrivez le total de chaque année, d’après vos archives. Laissez vide ce que vous ne connaissez pas. Les apprenants sans année connue sont comptés en {{ config('historique.ecole.reste') }}.</p>
      @error('saisie')<div class="alert-strip as-warn"><i class="fa-solid fa-triangle-exclamation"></i><span>{{ $message }}</span></div>@enderror
      <div class="table-responsive"><table class="sg-table"><thead><tr><th scope="col">Année</th><th scope="col">Apprenants</th><th scope="col">Projets</th><th scope="col">Certificats</th></tr></thead><tbody>@foreach (array_keys($saisie) as $a)<tr wire:key="s-{{ $a }}"><th scope="row">{{ $a }}</th>@foreach (['apprenants', 'projets', 'certificats'] as $k)<td><input type="number" min="0" inputmode="numeric" class="form-control @error("saisie.$a.$k") is-invalid @enderror" wire:model="saisie.{{ $a }}.{{ $k }}" placeholder="{{ $annees[$a][$k] ?? '' }}" aria-label="{{ ucfirst($k) }} en {{ $a }}"></td>@endforeach</tr>@endforeach</tbody></table></div>
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="closeModal">Annuler</button><button type="button" class="btn btn-primary" wire:click="enregistrer">Enregistrer</button></x-slot:footer>
    </x-modal>
  @endif
</div>
