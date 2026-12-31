{{-- Fiche complète d'une entreprise : tout ce qui a été renseigné, rubriques vides comprises. --}}
@php([$etat, $ton] = $co->etatResponsable())
@php($ligne = fn ($v) => filled($v) ? e($v) : '<span class="muted">Non renseigné</span>')
@php($nb = fn ($n) => $n === null ? '—' : number_format($n, 0, ',', ' '))
<div class="d-flex flex-wrap align-items-center gap-3 mb-4">
  @if ($co->logoUrl())<a href="{{ $co->logoUrl() }}" target="_blank" rel="noopener" title="Voir le logo en grand"><img src="{{ $co->logoUrl() }}" alt="Logo {{ $co->name }}" class="reco-logo xl"></a>@else<span class="reco-logo xl" title="Aucun logo"><i class="fa-solid fa-building"></i></span>@endif
  <div class="flex-grow-1" style="min-width:200px">
    <div class="h5 mb-1">{{ $co->name }}</div>
    <div class="small muted mb-2">Fiche remplie à {{ $co->completude() }} %{{ $co->manquants() ? ' · manque : '.implode(', ', $co->manquants()) : '' }}</div>
    <x-bar :pct="$co->completude()" :tone="$co->completude() === 100 ? 'ok' : 'cor'" />
  </div>
</div>
<section class="rf-bloc"><h3>Présentation</h3>
  @if ($co->description)<x-texte :v="$co->description" class="reco-presentation" />@else<p class="muted mb-0">Non renseigné</p>@endif
</section>
@foreach ([
  'Identité' => ['Secteur' => $co->sector, 'Ville, quartier' => $co->city, 'Adresse' => $co->address, 'Horaires' => $co->hours, 'Taille de l\'équipe' => $co->team_size, 'Site web' => $co->website],
  'Activité' => ['Produits et services' => $co->products, 'Clients visés' => $co->audience],
  'Mission de l\'étudiant' => ['Besoin' => $co->need, 'Objectifs' => $co->objectives],
  'Communication' => ['Ton à adopter' => $co->tone, 'À éviter' => $co->to_avoid, 'Couleurs de la marque' => $co->brand_colors],
] as $titre => $champs)
  <section class="rf-bloc"><h3>{{ $titre }}</h3>
    <dl>@foreach ($champs as $l => $v)<div><dt>{{ $l }}</dt><dd>@if ($l === 'Site web' && filled($v))<a href="{{ $v }}" target="_blank" rel="noopener">{{ $v }}</a>@elseif (filled($v) && in_array($titre, ['Activité', 'Mission de l\'étudiant', 'Communication'], true) && $l !== 'Couleurs de la marque')<x-texte :v="$v" />@else{!! $ligne($v) !!}@endif</dd></div>@endforeach</dl></section>
@endforeach
<section class="rf-bloc"><h3>Pages et réseaux sociaux ({{ $co->pages->count() }})</h3>
  @if ($co->pages->isEmpty())<p class="muted mb-0">Aucune page renseignée</p>
  @else<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Réseau</th><th>Page</th><th>Au départ</th><th>Aujourd'hui</th><th>Évolution</th></tr></thead><tbody>
    @foreach ($co->pages as $pg)<tr><td>{{ $pg->platform }}</td><td>@if ($pg->url)<a href="{{ $pg->url }}" target="_blank" rel="noopener">{{ $pg->name }}</a>@else{{ $pg->name }}@endif</td><td>{{ $nb($pg->followers_start) }}</td><td>{{ $nb($pg->followers_now) }}@if ($pg->followers_at)<div class="small muted">{{ $pg->followers_at->translatedFormat('j M Y') }}</div>@endif</td><td>@if ($pg->gain() !== null)<b>{{ $pg->gain() >= 0 ? '+' : '−' }}{{ $nb(abs($pg->gain())) }}</b>@else—@endif</td></tr>@endforeach
  </tbody></table></div>@endif
</section>
<section class="rf-bloc"><h3>Documents ({{ $co->documents->count() }})</h3>
  @if ($co->documents->isEmpty())<p class="muted mb-0">Aucun document ajouté</p>
  @else<div class="d-flex flex-wrap gap-2">@foreach ($co->documents as $d)<a class="file-chip" href="{{ route('fichier.reco.document', $d) }}" title="{{ $d->file_name }}"><i class="fa-solid fa-file-arrow-down"></i>{{ $d->title }}</a>@endforeach</div>@endif
</section>
<section class="rf-bloc"><h3>Responsable</h3>
  <dl>
    <div><dt>Nom</dt><dd>{!! $ligne($co->manager_name) !!}</dd></div>
    <div><dt>Fonction</dt><dd>{!! $ligne($co->manager_role) !!}</dd></div>
    <div><dt>WhatsApp</dt><dd><a href="{{ $co->whatsapp() }}" target="_blank" rel="noopener">{{ $co->manager_phone }}</a></dd></div>
    <div><dt>E-mail</dt><dd>@if ($mail = $co->user?->email ?? $co->manager_email)<a href="mailto:{{ $mail }}">{{ $mail }}</a>@else{!! $ligne(null) !!}@endif</dd></div>
    <div><dt>Compte</dt><dd><x-pill :tone="$ton">{{ $etat }}</x-pill></dd></div>
    @if ($co->invited_at)<div><dt>Invité le</dt><dd>{{ $co->invited_at->translatedFormat('j F Y, H:i') }}</dd></div>@endif
    @if ($co->accepted_at)<div><dt>Accepté le</dt><dd>{{ $co->accepted_at->translatedFormat('j F Y, H:i') }}</dd></div>@endif
    @if ($co->declined_at)<div><dt>Refusé le</dt><dd>{{ $co->declined_at->translatedFormat('j F Y, H:i') }}{{ $co->declined_reason ? ' : '.$co->declined_reason : '' }}</dd></div>@endif
    <div><dt>Dernière visite</dt><dd>{{ $co->last_access_at?->translatedFormat('j F Y, H:i') ?? 'Jamais' }}</dd></div>
  </dl></section>
<section class="rf-bloc"><h3>Étudiants accueillis ({{ $co->projects->count() }})</h3>
  @forelse ($co->projects as $x)<div class="reco-day-row"><x-photo-etudiant :s="$x->student" /><div class="flex-grow-1"><b>{{ $x->student->user->name }}</b><x-tag-eligibilite :s="$x->student" /><div class="small muted">{{ $x->formation->short_name }} · depuis le {{ $x->started_on->translatedFormat('j F Y') }}{{ $x->ended_reason ? ' · '.$x->ended_reason : '' }}</div></div><span class="d-flex align-items-center gap-2">@foreach ($x->reviews as $r)<span class="small" title="{{ \App\Models\RecoReview::MOMENTS[$r->moment] }}"><b>{{ $r->note() }}</b></span>@endforeach<x-pill :tone="$x->statusTone()">{{ $x->statusLabel() }}</x-pill><a class="btn btn-ghost btn-sm" href="{{ route('admin.reco.fiche', $x) }}" wire:navigate>Suivi</a></span></div>@empty<p class="muted mb-0">Aucun étudiant pour le moment</p>@endforelse
</section>
<section class="rf-bloc"><h3>Notes internes</h3>@if ($co->notes)<x-texte :v="$co->notes" class="mb-2" />@else<p class="mb-1">{!! $ligne(null) !!}</p>@endif<p class="small muted mb-0">Visibles de l'administration seulement · fiche créée le {{ $co->created_at->translatedFormat('j F Y') }}, modifiée le {{ $co->updated_at->translatedFormat('j F Y, H:i') }}</p></section>
