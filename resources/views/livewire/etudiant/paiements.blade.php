@php($due = $s->totalDue())
@php($paid = $s->totalPaid())
<div wire:poll.15s.visible>
  <div class="stat-grid mb-4">
    <x-kpi label="Montant de la formation" :value="fcfa($due - $s->penalties())" icon="fa-graduation-cap" tone="lav" :sub="$s->formations->pluck('code')->implode(' + ')" />
    <x-kpi label="Déjà payé" :value="fcfa($paid)" icon="fa-circle-check" tone="ok" :sub="$due ? round($paid / $due * 100).' % réglé' : ''" />
    <x-kpi label="Reste à payer" :value="fcfa($s->balance())" icon="fa-hourglass-half" :tone="$s->balance() ? 'cor' : 'ok'" :sub="$s->nextSchedule() ? 'Prochaine échéance : '.$s->nextSchedule()->due_on->translatedFormat('j F') : 'Formation soldée'" />
    <x-kpi label="Versements" :value="$s->payments->count()" icon="fa-receipt" tone="info" sub="Reçus disponibles" />
  </div>

  @php($prochain = $s->payments->isNotEmpty() ? $s->nextSchedule() : null)
  @if ($prochain && ! $prochain->isPenalty())
  <div class="alert-strip {{ $prochain->due_on->copy()->endOfDay()->isPast() ? 'as-warn' : 'as-info' }} mb-4"><i class="fa-solid fa-calendar-day"></i><span><b>Prochain versement : {{ fcfa($prochain->remaining()) }}</b> ({{ $prochain->label }}). {{ \App\Services\PenaltyService::rappelDate($prochain) }}</span></div>
  @endif
  @if ($tranche)
  <section class="panel pay-tranche"><div class="panel-b">
    <div class="pay-tranche-txt"><h2>Payer ma prochaine tranche</h2>
      <p class="mb-0"><x-fchip :code="$tranche->formation->code" /> <b>{{ $tranche->label }}</b> · échéance du {{ $tranche->due_on->translatedFormat('j F Y') }}</p></div>
    <div class="lib-dl">
      <div class="lib-dl-row"><span>Montant de la tranche</span><b>{{ fcfa($tranche->remaining()) }}</b></div>
      @if ($penalite)<div class="lib-dl-row"><span>Pénalité de retard</span><b class="text-danger">{{ fcfa($penalite) }}</b></div>@endif
      @if ($total > $tranche->remaining() + $penalite)<div class="lib-dl-row"><span>Frais de paiement en ligne</span><b>{{ fcfa($total - $tranche->remaining() - $penalite) }}</b></div>@endif
      <div class="lib-dl-row"><span>Total à payer</span><b>{{ fcfa($total) }}</b></div>
    </div>
    <div class="pay-tranche-act"><button type="button" class="btn btn-primary btn-lg" wire:click="payerTranche" wire:loading.attr="disabled" wire:target="payerTranche"><i class="fa-solid fa-lock"></i><span wire:loading.remove wire:target="payerTranche">Payer en ligne · {{ fcfa($total) }}</span><span wire:loading wire:target="payerTranche">Ouverture…</span></button>
      @error('xpaye')<p class="small text-danger mt-2 mb-0" role="alert">{{ $message }}</p>@enderror
      <p class="small muted mt-2 mb-0">Paiement sécurisé par XPaye. Votre solde et votre reçu se mettent à jour dès la confirmation.</p></div>
  </div></section>
  @elseif ($enLigne && $s->balance() && $s->payments->isEmpty())
  <div class="alert-strip as-info mb-4"><i class="fa-solid fa-circle-info"></i><span>Votre <b>premier versement</b> se règle directement auprès de l’EVC. Les tranches suivantes pourront se payer en ligne, ici.</span></div>
  @endif

  <x-panel title="Mon solde après versements">
    <div class="lib-dl mb-3">
      <div class="lib-dl-row"><span>Montant total des formations</span><b>{{ fcfa($due - $s->penalties()) }}</b></div>
      @if ($s->penalties())<div class="lib-dl-row"><span>Pénalité de retard</span><b class="text-danger">+ {{ fcfa($s->penalties()) }}</b></div>@endif
      <div class="lib-dl-row"><span>Versements déduits, premier versement inclus</span><b>− {{ fcfa($paid) }}</b></div>
      <div class="lib-dl-row"><span>Reste à solder</span><b>{{ fcfa($s->balance()) }}</b></div>
    </div>
    <p class="small muted mb-0">Le premier versement est inclus dans le prix total, ce n’est pas un supplément. Chaque paiement enregistré par l’administration diminue le reste à solder.</p>
    @if ($s->balance() && ($pr = \App\Services\PenaltyService::montant()))<p class="small muted mt-2 mb-0">Un solde réglé après sa date limite entraîne une pénalité unique de <b>{{ fcfa($pr) }}</b> (<a href="{{ url('/reglement-interieur') }}" target="_blank" rel="noopener">règlement intérieur, article 5.4</a>).</p>@endif
    @if ($paid > $due)<p class="small mt-2 mb-0">Avoir : <b>{{ fcfa($paid - $due) }}</b></p>@endif
  </x-panel>

  <div class="u-grid u-2-1 align-items-start">
    <div class="stack">
      <x-panel title="Échéancier" :p0="true">
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Échéance</th><th>Date</th><th class="text-end">Montant</th><th class="text-end">Réglé</th><th>État</th></tr></thead><tbody>
          @foreach ($schedules as $x)
            @php([$lbl, $tone] = $x->state())
            <tr><td><x-fchip :code="$x->formation->code" /> {{ $x->label }}</td><td>{{ $x->due_on->translatedFormat('j M Y') }}</td><td class="text-end">{{ fcfa($x->amount) }}</td><td class="text-end">{{ fcfa($x->paid()) }}</td><td><x-pill :tone="$tone" :class="$lbl === 'À venir' ? 'text-white' : ''">{{ $lbl }}</x-pill></td></tr>
          @endforeach
        </tbody></table></div>
      </x-panel>
      <x-panel title="Mes versements et reçus" :p0="true">
        @forelse ($s->payments as $p)
          <div class="row-item"><span class="icon-sq"><i class="fa-solid fa-receipt"></i></span>
            <div class="ri-main"><div class="ri-t">{{ fcfa($p->amount) }} · {{ $p->method }}</div><div class="ri-s">{{ $p->paid_on->translatedFormat('j F Y') }} · Reçu {{ $p->receipt_number }}</div></div>
            <a class="btn btn-ghost btn-sm" href="{{ route('pdf.recu', $p) }}" target="_blank"><i class="fa-solid fa-file-pdf"></i>Reçu</a></div>
        @empty
          <div class="p-4"><x-empty title="Aucun versement enregistré" /></div>
        @endforelse
      </x-panel>
      @if ($historique->isNotEmpty())<x-panel title="Mes livres achetés" sub="Payés à part de la formation" :p0="true">@include('livewire.etudiant._achats-livres')</x-panel>@endif
    </div>
    <x-panel :title="$tranche ? 'Autres moyens de paiement' : 'Comment payer ?'">
      <ol class="ps-3 mb-3 small d-flex flex-column gap-2">
        <li>Payez par <b>Orange Money, MTN MoMo, Moov Money ou Wave</b>, ou en espèces à l'accueil.</li>
        <li>Indiquez votre matricule <b class="mono">{{ $s->matricule }}</b> en motif.</li>
        <li>Envoyez la capture du paiement sur WhatsApp : votre reçu apparaît ici dès validation.</li>
      </ol>
      <a class="btn btn-primary w-100" target="_blank" rel="noopener" href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Paiement MY EVC — '.$s->name.' ('.$s->matricule.') : je vous envoie ma preuve de paiement.') }}"><i class="fa-brands fa-whatsapp"></i>Envoyer ma preuve de paiement</a>
      <p class="small muted mt-3 mb-0">Conditions : {{ $s->formations->map(fn ($f) => $f->code.' — '.$f->pay_rule)->implode(' · ') }}</p>
    </x-panel>
  </div>
</div>
