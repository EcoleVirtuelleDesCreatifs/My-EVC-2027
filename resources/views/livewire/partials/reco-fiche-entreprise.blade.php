<div class="d-flex gap-3 align-items-center mb-3">@if ($co->logoUrl())<img src="{{ $co->logoUrl() }}" alt="Logo {{ $co->name }}" class="reco-logo lg" loading="lazy">@endif<div class="min-w-0"><b>{{ $co->name }}</b><div class="small muted">{{ collect([$co->sector, $co->city])->filter()->implode(' · ') }}</div></div></div>
@if (! ($sansPresentation ?? false) && ($html = $co->presentation()))<div class="project-brief reco-presentation small mb-3">{!! $html !!}</div>@endif
<div class="small muted">Responsable</div><b>{{ $co->manager_name }}</b>@if ($co->manager_role)<span class="small muted">, {{ $co->manager_role }}</span>@endif
<div><a class="btn btn-ghost btn-sm mt-2 mb-2" href="{{ $co->whatsapp() }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i>{{ $co->manager_phone }}</a></div>
@foreach (['need' => 'Besoin', 'objectives' => 'Objectifs', 'products' => 'Produits et services', 'audience' => 'Clients visés', 'tone' => 'Ton à adopter', 'brand_colors' => 'Couleurs', 'to_avoid' => 'À éviter', 'hours' => 'Horaires', 'address' => 'Adresse'] as $k => $l)
  @if ($co->$k)<p class="small mb-2" style="white-space:pre-line"><b>{{ $l }} :</b> {{ $co->$k }}</p>@endif
@endforeach
@if ($co->website)<p class="small mb-2"><b>Site :</b> <a href="{{ $co->website }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://#', '', $co->website) }}</a></p>@endif
@if ($co->documents->isNotEmpty())<div class="small fw-bold mb-1">Documents</div><div class="d-flex flex-wrap gap-2">@foreach ($co->documents as $d)<a class="file-chip" href="{{ route('fichier.reco.document', $d) }}"><i class="fa-solid fa-file-arrow-down"></i>{{ $d->title }}</a>@endforeach</div>@endif
