@php
  use App\Models\Convention as M;
  [$label, $tone] = M::label($c);
  $st = $c->status; $i = $c->infos ?? [];
  $val = fn ($k) => ($i[$k] ?? '') !== '' ? $i[$k] : '—';
  $groupes = [
    'Entreprise' => [['Raison sociale', $val('ent_nom')], ['Secteur', $val('ent_secteur')], ['Registre du commerce', $val('ent_rc')], ['Adresse', $val('ent_adresse')], ['Téléphone', $val('ent_tel')], ['E-mail', $val('ent_mail')], ['Représentée par', trim($val('ent_rep').', '.($i['ent_fonction'] ?? ''), ', ')]],
    'Stage' => [['Dates', $c->starts_on && $c->ends_on ? $c->starts_on->translatedFormat('j F Y').' au '.$c->ends_on->translatedFormat('j F Y') : '—'], ['Mode', M::MODES[$i['mode'] ?? ''] ?? '—'], ['Lieu', $val('lieu')], ['Transport', ($i['transport'] ?? '') !== '' ? fcfa((int) $i['transport']).' par mois' : '—'],
      ['Indemnité', ($i['indemnite'] ?? '') !== '' ? fcfa((int) $i['indemnite']) : '—'], ['Tuteur', $val('tuteur')], ['Contact du tuteur', $val('tut_tel')], ['Présence', trim(($i['jours'] ?? '').' '.($i['horaires'] ?? '')) ?: '—'], ['Assurance', $val('assurance')], ['Missions', $val('missions')]],
  ];
@endphp
<div class="stack">
  <x-panel>
    <div class="d-flex align-items-center gap-3 mb-3 flex-wrap">
      <x-avatar :src="$c->student->photoUrl()" :name="$c->student->user->name" :size="48" />
      <div class="flex-grow-1 min-w-0"><a class="link-plain fw-bold" href="{{ route('admin.etudiant', $c->student) }}" wire:navigate>{{ $c->student->user->name }}</a>
        <div class="small muted"><span class="mono">{{ $c->student->matricule }}</span> · {{ $c->formation->name }}@if ($c->number) · <span class="mono">{{ $c->number }}</span>@endif</div></div>
      <x-pill :tone="$tone">{{ $label }}</x-pill>
    </div>
    @if ($c->note() !== null)<p class="mb-3"><b>Note du stage : {{ $c->note() }} / 100</b> <span class="small muted">@foreach (M::BAREME as $k => [$l, $max]){{ $loop->first ? '' : ' · ' }}{{ $l }} {{ $c->notation[$k] ?? 0 }}/{{ $max }}@endforeach</span></p>@endif
    @if ($st !== 'dispense')<x-convention-etapes :convention="$c" />@else<p class="mb-0">Motif de la dispense : {{ $c->feedback }}</p>@endif
  </x-panel>

  <div class="u-grid u-2-1 align-items-start">
    <div class="stack">
      <x-panel title="Décision de l’EVC">
        @if (in_array($st, ['deposee', 'verification', 'rapport_depose'], true))
          @php($rapport = $st === 'rapport_depose')
          @if (! $rapport && $c->starts_on?->isPast() && ! $c->starts_on->isToday())<div class="alert-strip as-warn mb-3"><i class="fa-solid fa-triangle-exclamation"></i><span>Le premier jour prévu ({{ $c->starts_on->translatedFormat('j F Y') }}) est déjà passé. La convention interdit de commencer avant votre validation : demandez de nouvelles dates si besoin.</span></div>@endif
          <p class="small muted">{{ $rapport ? 'Relisez le rapport, reportez les notes de la fiche signée, puis décidez.' : 'Ouvrez la convention signée, comparez-la aux informations ci-dessous, puis décidez.' }}</p>
          @foreach ($rapport ? ['rapport', 'notation', 'attestation'] : ['signee'] as $k)@if ($x = $c->latest($k))<div class="mb-2"><x-convention-fichier :fichier="$x" /></div>@endif @endforeach
          @if ($rapport)
            <fieldset class="cv-notes" x-data="{ total: 0, calculer() { this.total = [...this.$root.querySelectorAll('input')].reduce((t, i) => t + (parseInt(i.value) || 0), 0) } }" x-on:input="calculer()"><legend class="form-label">Notes de la fiche signée</legend>
              @foreach (M::BAREME as $k => [$l, $max])
                <div class="cv-note"><label for="cvN-{{ $k }}">{{ $l }}</label><span><input class="form-control @error('notes.'.$k) is-invalid @enderror" id="cvN-{{ $k }}" type="number" min="0" max="{{ $max }}" inputmode="numeric" wire:model="notes.{{ $k }}"> / {{ $max }}</span>@error('notes.'.$k)<small class="text-danger">{{ $message }}</small>@enderror</div>
              @endforeach
              <div class="cv-note tot"><b>Total</b><b><span x-text="total">0</span> / 100</b></div>
            </fieldset>
          @endif
          <label class="form-label mt-2" for="cvDec">Message à l’étudiant <span class="small muted">(obligatoire pour demander des ajustements{{ $rapport ? '' : ' ou rejeter' }})</span></label>
          <textarea class="form-control" id="cvDec" rows="3" wire:model="message" placeholder="Ex. : le cachet de l’entreprise manque en page 3."></textarea>
          <div class="cv-actions">
            @if ($rapport)
              <button class="btn btn-primary" wire:click="decider('valider_rapport')" wire:confirm="Valider le rapport et les notes ? La fiche de notation recevra les notes, la signature du Directeur général et le cachet. Le stage sera validé pour la certification." wire:loading.attr="disabled"><i class="fa-solid fa-circle-check"></i>Valider le rapport</button>
              <button class="btn btn-ghost" wire:click="decider('reprendre_rapport')" wire:loading.attr="disabled"><i class="fa-solid fa-rotate"></i>Demander des compléments</button>
            @else
              <button class="btn btn-primary" wire:click="decider('valider')" wire:confirm="Valider cette convention ? La date, la signature d’{{ \App\Models\Setting::get('convention_responsable') }} et le cachet de l’EVC s’inscriront dans le PDF. L’étudiant pourra commencer son stage." wire:loading.attr="disabled"><i class="fa-solid fa-circle-check"></i>Valider la convention</button>
              @if ($st === 'deposee')<button class="btn btn-ghost" wire:click="decider('verifier')" wire:loading.attr="disabled"><i class="fa-solid fa-magnifying-glass"></i>Mettre en vérification</button>@endif
              <button class="btn btn-ghost" wire:click="decider('corriger')" wire:loading.attr="disabled"><i class="fa-solid fa-rotate"></i>Demander des ajustements</button>
              <button class="btn btn-ghost text-danger" wire:click="decider('rejeter')" wire:confirm="Rejeter cette convention ? L’étudiant devra en préparer une nouvelle." wire:loading.attr="disabled"><i class="fa-solid fa-ban"></i>Rejeter</button>
            @endif
          </div>
        @elseif ($st === 'dispense')
          <button class="btn btn-ghost" wire:click="annulerDispense" wire:confirm="Annuler la dispense ? L’étudiant devra effectuer un stage.">Annuler la dispense</button>
        @else
          <p class="mb-0">{{ ['brouillon' => 'L’étudiant a demandé sa convention. Il doit maintenant la remplir.', 'a_signer' => 'La convention est remplie. L’étudiant la fait signer par l’entreprise.', 'a_corriger' => 'L’étudiant doit déposer une version corrigée.', 'rejetee' => 'L’étudiant peut préparer une nouvelle convention.',
            'rapport_a_reprendre' => 'L’étudiant doit déposer un rapport complété.', 'terminee' => 'Stage validé : la condition est remplie pour la certification.'][$st] ?? ($c->rapportOuvert() ? 'Le dépôt est ouvert. L’étudiant doit déposer son rapport et sa fiche de notation.' : 'Convention validée. L’étudiant pourra déposer son rapport et sa fiche de notation à partir du '.$c->ouvertureDepot()->translatedFormat('j F Y').'.') }}</p>
          @if ($st === 'validee' && ! $c->rapportOuvert())
            <button class="btn btn-primary mt-3" wire:click="ouvrirDepot" wire:confirm="Ouvrir le dépôt maintenant ? L’étudiant sera prévenu qu’il peut déposer son rapport et sa fiche de notation." wire:loading.attr="disabled"><i class="fa-solid fa-lock-open"></i>Ouvrir le dépôt maintenant</button>
            <p class="small muted mt-2 mb-0">À utiliser si le stage se termine plus tôt que prévu.</p>
          @endif
          @php($rouvrir = ['validee' => 'rouvrir', 'rejetee' => 'rouvrir', 'a_corriger' => 'rouvrir', 'terminee' => 'rouvrir_rapport'][$st] ?? null)
          @if ($rouvrir)
            <details class="mt-3"><summary class="link-evc" style="cursor:pointer">Revenir sur cette décision</summary>
              <label class="form-label mt-2" for="cvRe">Motif envoyé à l’étudiant</label><textarea class="form-control" id="cvRe" rows="2" wire:model="message"></textarea>
              <button class="btn btn-ghost btn-sm mt-2" wire:click="decider('{{ $rouvrir }}')">{{ $rouvrir === 'rouvrir' ? 'Remettre en vérification' : 'Remettre le rapport en relecture' }}</button></details>
          @endif
        @endif
        @error('message')<div class="small text-danger mt-2" role="alert">{{ $message }}</div>@enderror
      </x-panel>

      @if ($c->infos)
        <x-panel title="Informations saisies par l’étudiant">
          <x-slot:tools><a class="btn btn-ghost btn-sm" href="{{ route('pdf.convention.remplie', ['convention' => $c, 'voir' => 1]) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>PDF rempli</a></x-slot:tools>
          @foreach ($groupes as $g => $lignes)
            <h3 class="cv-h">{{ $g }}</h3><dl class="cv-dl">@foreach ($lignes as [$l, $v])<div><dt>{{ $l }}</dt><dd>{{ $v }}</dd></div>@endforeach</dl>
          @endforeach
        </x-panel>
      @endif
    </div>

    <div class="stack">
      @if ($c->validated_at)<a class="btn btn-ghost w-100" href="{{ route('pdf.convention.remplie', ['convention' => $c, 'voir' => 1]) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-signature"></i>Convention cachetée</a>
        <a class="btn btn-ghost w-100" href="{{ route('pdf.convention.fiche', ['convention' => $c, 'voir' => 1]) }}" target="_blank" rel="noopener"><i class="fa-solid fa-star-half-stroke"></i>{{ $c->note() !== null && $c->completed_at ? 'Fiche de notation cachetée' : 'Fiche de notation' }}</a>
        <a class="btn btn-ghost w-100" href="{{ route('pdf.convention', $c) }}" target="_blank" rel="noopener"><i class="fa-solid fa-stamp"></i>Avis de validation</a>@endif
      @if ($c->files->isNotEmpty())<x-panel title="Tous les dépôts" sub="Chaque version est conservée."><div class="stack-sm">@foreach ($c->files as $x)<x-convention-fichier :fichier="$x" />@endforeach</div></x-panel>@endif
      @if ($c->events->isNotEmpty())<x-panel title="Suivi"><x-convention-historique :convention="$c" /></x-panel>@endif
    </div>
  </div>
</div>
