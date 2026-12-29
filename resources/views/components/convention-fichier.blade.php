@props(['fichier'])
<div class="rp-file cv-file">
  <span class="icon-sq"><i class="fa-solid {{ $fichier->icon() }}"></i></span>
  <span class="cv-fname"><b>{{ $fichier->original_name }}</b><small>{{ \App\Models\ConventionFile::KINDS[$fichier->kind] }} · v{{ $fichier->version }} · {{ $fichier->sizeLabel() }}</small></span>
  @if ($fichier->inlineMime())<a class="btn btn-quiet btn-sm btn-icon" href="{{ route('fichier.convention', ['file' => $fichier, 'voir' => 1]) }}" target="_blank" rel="noopener" aria-label="Ouvrir {{ $fichier->original_name }}"><i class="fa-solid fa-eye"></i></a>@endif
  <a class="btn btn-quiet btn-sm btn-icon" href="{{ route('fichier.convention', $fichier) }}" aria-label="Télécharger {{ $fichier->original_name }}"><i class="fa-solid fa-download"></i></a>
</div>
