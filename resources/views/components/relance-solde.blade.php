@props(['s'])
{{-- Fiche étudiant : relancer pour tout le solde, pénalité comprise. --}}
@php($r = $s->relanceSolde())
@if ($r)
  @php($montant = \App\Services\PenaltyService::montant())
  @php($lignes = $s->scheduleRows())
  @php($sansPenalite = $lignes->filter(fn ($x) => app(\App\Services\PenaltyService::class)->applicable($x)))
  @php($depuis = \App\Models\Setting::get('penalite_depuis'))
  @php($aVenir = $montant && $depuis ? $lignes->first(fn ($x) => $x->isSolde() && ! $x->penalty_waived_at && $x->remaining() > 0 && $x->due_on->toDateString() >= $depuis && $x->due_on->copy()->endOfDay()->isFuture()) : null)
  <section class="rs-bloc {{ $r['retard'] ? 'retard' : '' }}">
    <div class="rs-montant"><h2>Relance du solde</h2><strong>{{ fcfa($r['total']) }}</strong>
      @if ($r['penalite'])<dl><div><dt>Solde impayé</dt><dd>{{ fcfa($r['total'] - $r['penalite']) }}</dd></div><div><dt>Pénalité de retard</dt><dd>+ {{ fcfa($r['penalite']) }}</dd></div></dl>
      @else<p>{{ $r['retard'] ? 'Échéance dépassée.' : 'Pas encore en retard.' }}@if ($aVenir) Une pénalité de {{ fcfa($montant) }} s’ajoutera après le {{ $aVenir->due_on->translatedFormat('j F Y') }}.@endif</p>@endif</div>
    <div class="rs-actions">
      <div class="d-flex flex-wrap gap-2">
        @if ($wa = $s->relanceSoldeWhatsapp($r))<a class="btn btn-wa" href="{{ $wa }}" target="_blank" rel="noopener" wire:click="noterRelanceWhatsapp({{ $s->id }})"><i class="fa-brands fa-whatsapp"></i>Relancer par WhatsApp</a>@else<span class="small muted align-self-center">Numéro WhatsApp absent</span>@endif
        <button type="button" class="btn btn-primary" wire:click="relancerSolde({{ $s->id }})" wire:loading.attr="disabled" wire:target="relancerSolde" wire:confirm="Envoyer un e-mail à {{ $s->user->name }} pour {{ fcfa($r['total']) }}{{ $r['penalite'] ? ', pénalité de '.fcfa($r['penalite']).' comprise' : '' }} ?"><i class="fa-solid fa-envelope"></i>Relancer par e-mail</button>
        @foreach ($sansPenalite as $x)<button type="button" class="btn btn-ghost" wire:click="appliquerPenalite({{ $x->id }})" wire:confirm="Ajouter la pénalité de {{ fcfa($montant) }} sur « {{ $x->label }} » ? L’étudiant sera prévenu, et les relances suivantes la compteront."><i class="fa-solid fa-triangle-exclamation"></i>Ajouter la pénalité{{ $sansPenalite->count() > 1 ? ' '.$x->formation?->code : '' }} de {{ fcfa($montant) }}</button>@endforeach
      </div>
      <x-relances-solde :s="$s" :envois="\App\Models\Student::relancesAutomatiques(collect([$s]))->get($s->id)" :journal="\App\Models\AuditLog::where('subject', 'like', $s->matricule.' —%')->where('action', 'like', \App\Models\Student::RELANCE_SOLDE.'%')->latest('created_at')->latest('id')->get()" />
    </div>
  </section>
@endif
