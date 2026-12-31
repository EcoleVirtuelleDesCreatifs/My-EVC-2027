@props(['s', 'envois', 'journal'])
{{-- Relances de paiement déjà faites : automatiques, par e-mail, par WhatsApp. --}}
@php($suivante = $s->prochaineRelanceSolde())
@php($mains = $journal->reject(fn ($l) => str_ends_with($l->action, 'automatique')))
@php($parWa = $journal->filter(fn ($l) => str_contains($l->action, 'WhatsApp'))->pluck('created_at')) @php($parMail = $mains->reject(fn ($l) => str_ends_with($l->action, 'WhatsApp'))->pluck('created_at'))
<ul class="rel-etat">
  @foreach ([['fa-solid fa-robot', 'Relance automatique', $envois, true], ['fa-solid fa-envelope', 'Relancé par e-mail', $parMail, false], ['fa-brands fa-whatsapp', 'Relancé par WhatsApp', $parWa, false]] as [$ico, $quoi, $dates, $toujours])
    @if ($dates->isNotEmpty())<li class="fait"><i class="{{ $ico }}" aria-hidden="true"></i><span><b>{{ $quoi }} {{ $dates->count() }} fois</b><small>{{ $dates->count() > 1 ? 'Dernière fois le' : 'Le' }} {{ $dates->first()->translatedFormat('j M à H\hi') }}</small></span><i class="fa-solid fa-circle-check ok" aria-hidden="true"></i></li>
    @elseif ($toujours)<li><i class="{{ $ico }}" aria-hidden="true"></i><span><b>{{ $quoi }}</b><small>Pas encore envoyée</small></span></li>@endif
  @endforeach
</ul>
@if ($suivante)<div class="ri-s">Prochain e-mail automatique le {{ $suivante->translatedFormat('j M Y à H\hi') }}</div>@endif
@if ($envois->count() > 1)<details class="rel-dates" wire:ignore.self><summary>Voir les dates des relances automatiques</summary><ol>@foreach ($envois->reverse() as $d)<li>{{ $d->translatedFormat('j M Y à H\hi') }}</li>@endforeach</ol></details>@endif
