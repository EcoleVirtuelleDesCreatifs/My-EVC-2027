@php
  use App\Models\Convention as M;
  $st = $c->status ?? 'brouillon';
  [$label, $tone] = M::label($c);
  $modifiable = in_array($st, M::MODIFIABLE, true);
  $rempli = (bool) $c?->filled_at;
  $peutDeposer = $rempli && in_array($st, M::DEPOT_CONVENTION, true);
  $rapportOuvert = (bool) $c?->rapportOuvert();
  $formulaire = $f && $c && $modifiable && $panneau === 'remplir';
  $depot = $peutDeposer && $panneau === 'deposer';
  $depotRapport = $rapportOuvert && $panneau === 'rapport';
  $enStage = $c?->validated_at !== null && $st !== 'terminee';   // la convention est validée : seule la fiche s'envoie encore
  $envoyee = $c?->events->firstWhere('title', $enStage ? 'Fiche de notation envoyée à l’entreprise' : 'Convention envoyée à l’entreprise');
  $apres = 'Possible après l’enregistrement de votre convention.';
  $traitement = in_array($st, ['deposee', 'verification'], true) ? 'Convention en cours de vérification.' : 'Convention déjà validée.';
  // Action à mettre en avant
  $suite = match (true) {
      ! $c => 'demander',
      $st === 'brouillon' => 'remplir',
      $st === 'a_signer' => $envoyee ? 'deposer' : 'envoyer',
      $st === 'a_corriger' => 'deposer',
      $st === 'rejetee' => 'remplir',
      $rapportOuvert && $st !== 'rapport_depose' => 'rapport',
      default => '',
  };
  // [clé, icône, titre, texte, possible ?, type, cible]
  $actions = ! $f || $st === 'dispense' ? [] : [
      ['demander', 'fa-paper-plane', 'Demander ma convention', $c ? 'Demande envoyée le '.$c->created_at->translatedFormat('j F Y').'.' : 'L’EVC est prévenue et votre dossier s’ouvre.', ! $c, 'wire', 'demander'],
      ['remplir', 'fa-pen-to-square', $st === 'brouillon' ? ($c?->infos ? 'Continuer ma convention' : 'Remplir ma convention') : 'Modifier ma convention',
          ! $c ? 'Possible après votre demande.' : ($modifiable ? $remplis.' champs obligatoires remplis sur '.$total.'.' : $traitement), $c && $modifiable, 'wire', "ouvrir('remplir')"],
      ['apercu', 'fa-eye', $c ? 'Voir l’aperçu' : 'Lire le modèle', $c ? 'Le PDF avec vos réponses.' : 'Les 3 pages de la convention EVC.', true, 'voir', $c ? route('pdf.convention.remplie', ['convention' => $c, 'voir' => 1]) : route('etudiant.convention.modele', ['voir' => 1])],
      ['telecharger', 'fa-file-arrow-down', $c?->validated_at ? 'Télécharger la convention cachetée' : 'Télécharger le PDF', $rempli ? 'Pour l’imprimer ou l’envoyer vous-même.' : $apres, $rempli, 'lien', $c ? route('pdf.convention.remplie', $c) : ''],
      ['notation', 'fa-star-half-stroke', $st === 'terminee' ? 'Fiche de notation cachetée' : 'Fiche de notation', $st === 'terminee' ? 'Avec vos notes et le visa de l’EVC.' : ($rempli ? 'À remettre à votre maître de stage.' : $apres), $rempli, 'lien', $c ? route('pdf.convention.fiche', $c) : ''],
      ['envoyer', 'fa-envelope', $enStage ? 'Envoyer la fiche de notation' : 'Envoyer à l’entreprise', ! $rempli ? $apres : (! $modifiable && ! $enStage ? $traitement : ($envoyee ? 'Envoyée le '.$envoyee->created_at->translatedFormat('j F à H\hi').'.' : ($enStage ? 'À votre maître de stage, à ' : 'Convention et fiche jointes, à ').($c->infos['ent_mail'] ?? '').'.')), $rempli && ($modifiable || $enStage), 'envoyer', 'envoyer'],
      ['deposer', 'fa-cloud-arrow-up', $st === 'deposee' ? 'Remplacer la convention déposée' : 'Déposer la convention signée', ! $rempli ? $apres : ($peutDeposer ? ($st === 'deposee' ? 'Possible tant que la vérification n’a pas commencé.' : 'Signée et cachetée par l’entreprise.') : $traitement), $peutDeposer, 'wire', "ouvrir('deposer')"],
      ['rapport', 'fa-file-lines', $st === 'rapport_depose' ? 'Remplacer mon rapport' : 'Déposer mon rapport et ma fiche', $rapportOuvert ? 'Avec la fiche de notation signée.' : ($st === 'terminee' ? 'Rapport validé.' : ($c?->validated_at ? 'À partir du '.$c->ouvertureDepot()->translatedFormat('j F Y').'.' : 'À la fin de votre stage.')), $rapportOuvert, 'wire', "ouvrir('rapport')"],
      ['question', 'fa-message', 'Poser une question', 'Écrivez à l’équipe EVC.', true, 'page', route('myevc.messagerie')],
  ];
@endphp
<div class="stack">
  @if (! $f)
    <x-panel><x-empty title="Aucun stage à effectuer" text="Votre session n’est pas concernée par la convention de stage." /></x-panel>
  @else
    @if ($formations->count() > 1)
      <div class="cv-tabs" role="group" aria-label="Formation">
        @foreach ($formations as $x)<button type="button" class="btn btn-sm {{ $x->id === $f->id ? 'btn-primary' : 'btn-ghost' }}" wire:click="$set('formationId', {{ $x->id }})">{{ $x->short_name }}</button>@endforeach
      </div>
    @endif

    <x-panel :title="$c?->company_name ? 'Stage chez '.$c->company_name : 'Ma convention de stage'" :sub="$c?->number">
      <x-slot:tools><x-pill :tone="$tone">{{ $label }}</x-pill></x-slot:tools>
      @if ($st === 'dispense')
        <p class="mb-0"><i class="fa-solid fa-circle-check text-success me-1"></i>L’EVC vous dispense de stage pour cette formation. La condition est remplie pour votre certification.</p>
      @else
        <x-convention-etapes :convention="$c" />
      @endif
      @if ($c?->feedback && $st !== 'dispense')
        <div class="rp-feedback {{ in_array($st, ['a_corriger', 'rejetee', 'rapport_a_reprendre']) ? 'bad' : 'ok' }}"><b><i class="fa-solid fa-comment-dots me-1"></i>Message de l’EVC</b><p class="mb-0" style="white-space:pre-line">{{ $c->feedback }}</p></div>
      @endif
    </x-panel>

    @if ($actions)
      <x-panel title="Mes actions">
        <div class="cv-opts">
          @foreach ($actions as [$k, $ico, $titre, $texte, $ok, $type, $cible])
            @php($cls = 'cv-opt'.($k === $suite ? ' main' : '').(! $ok ? ' off' : '').($panneau !== '' && $panneau === $k ? ' open' : ''))
            @if (! $ok)
              <div class="{{ $cls }}" aria-disabled="true"><i class="fa-solid {{ $k === 'demander' || ($k === 'rapport' && $st === 'terminee') ? 'fa-check' : 'fa-lock' }}"></i><b>{{ $titre }}</b><span>{{ $texte }}</span></div>
            @elseif ($type === 'wire')
              <button type="button" class="{{ $cls }}" wire:click="{{ $cible }}" wire:loading.attr="disabled"><i class="fa-solid {{ $ico }}"></i><b>{{ $titre }}</b><span>{{ $texte }}</span></button>
            @elseif ($type === 'envoyer')
              <button type="button" class="{{ $cls }}" wire:click="envoyer" wire:confirm="{{ $enStage ? 'Envoyer la fiche de notation' : 'Envoyer la convention et la fiche de notation' }} à {{ $c->infos['ent_mail'] ?? '' }} ?" wire:loading.attr="disabled" wire:target="envoyer"><i class="fa-solid {{ $ico }}"></i><b>{{ $titre }}</b><span>{{ $texte }}</span></button>
            @else
              <a class="{{ $cls }}" href="{{ $cible }}" @if ($type === 'voir') target="_blank" rel="noopener" @elseif ($type === 'page') wire:navigate @endif><i class="fa-solid {{ $ico }}"></i><b>{{ $titre }}</b><span>{{ $texte }}</span></a>
            @endif
          @endforeach
        </div>
        @error('envoi')<div class="alert-strip as-warn mt-3" role="alert">{{ $message }}</div>@enderror
      </x-panel>
    @endif

    @php($gauche = $formulaire || $depot || $depotRapport || in_array($st, ['deposee', 'verification', 'terminee'], true) || ($st === 'validee' && ! $c->rapportAttendu()) || $errors->has('infos'))
    <div class="u-grid {{ $gauche ? 'u-2-1' : '' }} align-items-start">
      <div class="stack {{ $gauche ? '' : 'd-none' }}">
        {{-- Où en est la convention --}}
        @if ($st === 'verification')
          <div class="alert-strip as-info"><i class="fa-solid fa-magnifying-glass"></i><span><b class="at">L’EVC vérifie votre convention</b>Vous serez prévenu par e-mail dès la décision. Attendez la validation avant de commencer votre stage.</span></div>
        @elseif ($st === 'deposee')
          <div class="alert-strip as-info"><i class="fa-solid fa-hourglass-half"></i><span><b class="at">Convention bien reçue</b>L’EVC va la vérifier. Le stage commence seulement après la validation.</span></div>
        @elseif ($st === 'validee' && ! $c->rapportAttendu())
          <div class="alert-strip as-ok"><i class="fa-solid fa-briefcase"></i><span><b class="at">{{ $c->stageCommence() ? 'Votre stage est en cours' : 'Vous pouvez commencer votre stage le '.$c->starts_on->translatedFormat('j F Y') }}</b>Tenez votre journal de bord et remettez la fiche de notation à votre maître de stage. Rapport et fiche signée à déposer ici à partir du {{ $c->ouvertureDepot()->translatedFormat('j F Y') }}.</span></div>
        @elseif ($st === 'terminee')
          <div class="alert-strip as-ok"><i class="fa-solid fa-award"></i><span><b class="at">Stage validé{{ $c->note() !== null ? ' : '.$c->note().' / 100' : '' }}</b>La condition de stage est remplie pour votre certification. <a class="link-evc" href="{{ route('etudiant.certificat') }}" wire:navigate>Voir mes conditions de certification</a></span></div>
        @endif

        {{-- 1. Remplir --}}
        @if ($formulaire)
          <x-panel wire:key="p-remplir" x-data="" x-init="$el.scrollIntoView({ behavior: 'smooth', block: 'start' })" class="cv-ancre" title="Remplir ma convention" sub="Vos réponses s’inscrivent directement dans le PDF officiel.">
            <x-slot:tools><span class="small muted" aria-live="polite"><span wire:loading wire:target="infos"><i class="fa-solid fa-spinner fa-spin me-1"></i>Enregistrement…</span><span wire:loading.remove wire:target="infos">@if ($enregistre)<i class="fa-solid fa-circle-check text-success me-1"></i>Enregistré à {{ $enregistre }}@endif</span></span></x-slot:tools>
            <form wire:submit="enregistrer" class="cv-form" novalidate>
              <div class="cv-prog"><x-bar :pct="$total ? $remplis / $total * 100 : 0" tone="ok" /><span class="small muted">{{ $remplis }} / {{ $total }} champs obligatoires</span></div>
              <fieldset><legend>Vous</legend>
                <div class="cv-grid cv-auto">
                  @foreach (['Nom et prénoms' => $s->user->name, 'Filière' => $f->name, 'Promotion' => $c->promotion()?->name ?? 'À compléter par l’EVC'] as $l => $v)
                    <div class="{{ $loop->first ? 'cv-full' : '' }}"><label class="form-label" for="cvA{{ $loop->index }}">{{ $l }} <span class="small muted"><i class="fa-solid fa-lock ms-1"></i> automatique</span></label><input class="form-control" id="cvA{{ $loop->index }}" value="{{ $v }}" readonly></div>
                  @endforeach
                </div>
                <div class="cv-grid">
                  <x-convention-champ k="st_naissance" /><x-convention-champ k="st_tel" type="tel" mode="tel" /><x-convention-champ k="st_mail" type="email" mode="email" /><x-convention-champ k="representant" />
                </div>
              </fieldset>
              <fieldset><legend>L’entreprise d’accueil</legend>
                <div class="cv-grid">
                  <x-convention-champ k="ent_nom" /><x-convention-champ k="ent_secteur" /><x-convention-champ k="ent_adresse" /><x-convention-champ k="ent_rc" />
                  <x-convention-champ k="ent_tel" type="tel" mode="tel" /><x-convention-champ k="ent_mail" type="email" mode="email" />
                  <x-convention-champ k="ent_rep" /><x-convention-champ k="ent_fonction" />
                </div>
              </fieldset>
              <fieldset><legend>Le stage</legend>
                <div class="cv-grid">
                  <div class="cv-full"><span class="form-label d-block">Le stage se fait</span>
                    <div class="cv-seg">@foreach (M::MODES as $k => $l)<input type="radio" class="btn-check" name="cvMode" id="cvM-{{ $k }}" value="{{ $k }}" wire:model.live="infos.mode"><label class="btn btn-ghost btn-sm" for="cvM-{{ $k }}">{{ $l }}</label>@endforeach</div>
                    @error('infos.mode')<div class="small text-danger mt-1">{{ $message }}</div>@enderror</div>
                  @if (in_array($infos['mode'] ?? '', ['presentiel', 'mixte'], true))
                    <x-convention-champ k="lieu" /><x-convention-champ k="transport" mode="numeric" aide="En présentiel, l’entreprise prend en charge votre transport." />
                  @endif
                  <x-convention-champ k="du" type="date" /><x-convention-champ k="au" type="date" aide="Un mois de stage au minimum." />
                  <x-convention-champ k="jours" /><x-convention-champ k="horaires" />
                  <x-convention-champ k="tuteur" /><x-convention-champ k="tut_fonction" /><x-convention-champ k="tut_tel" class="cv-full" />
                  <x-convention-champ k="missions" type="textarea" class="cv-full" />
                  <x-convention-champ k="indemnite" mode="numeric" /><x-convention-champ k="assurance" />
                </div>
              </fieldset>
              <div class="cv-actions">
                <button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="enregistrer"><i class="fa-solid fa-floppy-disk"></i>Enregistrer</button>
                <a class="btn btn-ghost" href="{{ route('pdf.convention.remplie', ['convention' => $c, 'voir' => 1]) }}" target="_blank" rel="noopener"><i class="fa-solid fa-eye"></i>Aperçu</a>
                <button type="button" class="btn btn-ghost" wire:click="telecharger" wire:loading.attr="disabled" wire:target="telecharger"><i class="fa-solid fa-file-arrow-down"></i>Télécharger</button>
                <button type="button" class="btn btn-quiet" wire:click="ouvrir('')">Fermer</button>
              </div>
            </form>
          </x-panel>
        @endif

        {{-- 2. Déposer --}}
        @if ($depot)
          <x-panel wire:key="p-deposer" x-data="" x-init="$el.scrollIntoView({ behavior: 'smooth', block: 'start' })" class="cv-ancre" :title="$st === 'deposee' ? 'Remplacer le fichier déposé' : 'Déposer la convention signée'" sub="PDF, JPG ou PNG · 20 Mo max.">
            <form wire:submit="deposer" class="d-flex flex-column gap-3">
              <div><label class="form-label" for="cvFile">Convention signée par l’entreprise et par vous</label>
                <input type="file" id="cvFile" class="form-control @error('fichier') is-invalid @enderror" wire:model="fichier" accept=".pdf,.jpg,.jpeg,.png">
                <div wire:loading wire:target="fichier" class="small muted mt-1"><i class="fa-solid fa-spinner fa-spin me-1"></i>Envoi du fichier…</div>
                @error('fichier')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
              <div><div class="form-check"><input class="form-check-input" type="checkbox" id="cvLu" wire:model="approuve"><label class="form-check-label small" for="cvLu">J’ai lu et j’approuve cette convention. Mon dépôt vaut lecture, approbation et signature.</label></div>
                @error('approuve')<div class="small text-danger">{{ $message }}</div>@enderror</div>
              <div><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="deposer,fichier"><i class="fa-solid fa-cloud-arrow-up"></i>Déposer ma convention</button></div>
            </form>
          </x-panel>
        @endif

        {{-- 3. Rapport --}}
        @if ($depotRapport)
          <x-panel wire:key="p-rapport" x-data="" x-init="$el.scrollIntoView({ behavior: 'smooth', block: 'start' })" class="cv-ancre" :title="$st === 'rapport_depose' ? 'Remplacer mon rapport' : 'Déposer mon rapport et ma fiche de notation'" sub="PDF, Word ou OpenDocument · 20 Mo max.">
            <form wire:submit="deposerRapport" class="d-flex flex-column gap-3">
              <div><label class="form-label" for="cvRap">Rapport de stage</label><input type="file" id="cvRap" class="form-control @error('rapport') is-invalid @enderror" wire:model="rapport" accept=".pdf,.doc,.docx,.odt">@error('rapport')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
              @php($ficheDeposee = $c->latest('notation'))
              <div><label class="form-label" for="cvNot">Fiche de notation signée par le maître de stage @if ($ficheDeposee)<span class="small muted">(déjà déposée, à joindre seulement pour la remplacer)</span>@endif</label><input type="file" id="cvNot" class="form-control @error('notation') is-invalid @enderror" wire:model="notation" accept=".pdf,.jpg,.jpeg,.png">@error('notation')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
              <div><label class="form-label" for="cvAtt">Attestation de fin de stage <span class="small muted">(remise par l’entreprise, facultatif)</span></label><input type="file" id="cvAtt" class="form-control @error('attestation') is-invalid @enderror" wire:model="attestation" accept=".pdf,.jpg,.jpeg,.png">@error('attestation')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
              <div><label class="form-label" for="cvMsg">Message pour l’EVC <span class="small muted">(facultatif)</span></label><textarea id="cvMsg" class="form-control" rows="2" wire:model="message"></textarea></div>
              <div wire:loading wire:target="rapport,notation,attestation" class="small muted"><i class="fa-solid fa-spinner fa-spin me-1"></i>Envoi du fichier…</div>
              <div><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="deposerRapport,rapport,notation,attestation"><i class="fa-solid fa-cloud-arrow-up"></i>Déposer</button></div>
            </form>
          </x-panel>
        @endif

        @error('infos')<div class="alert-strip as-warn" role="alert">{{ $message }}</div>@enderror
      </div>

      <div class="stack">
        @if ($c && ($c->files->isNotEmpty() || $c->validated_at))
          <x-panel title="Mes documents">
            <div class="stack-sm">
              @if ($c->validated_at)<a class="btn btn-ghost w-100" href="{{ route('pdf.convention.remplie', $c) }}"><i class="fa-solid fa-file-signature"></i>Convention cachetée</a>
                <a class="btn btn-ghost w-100" href="{{ route('pdf.convention', $c) }}" target="_blank" rel="noopener"><i class="fa-solid fa-stamp"></i>Avis de validation de l’EVC</a>@endif
              @foreach (array_keys(\App\Models\ConventionFile::KINDS) as $k)@if ($x = $c->latest($k))<x-convention-fichier :fichier="$x" />@endif @endforeach
            </div>
          </x-panel>
        @endif
        @if ($c?->events->isNotEmpty())
          <x-panel title="Suivi"><x-convention-historique :convention="$c" /></x-panel>
        @else
          <x-panel title="Comment ça marche">
            <ol class="small mb-0 ps-3 cv-aide">
              <li>Vous demandez votre convention.</li><li>Vous la remplissez et l’enregistrez ici.</li><li>Vous l’envoyez à l’entreprise, avec la fiche de notation.</li><li>L’entreprise signe et vous le renvoie.</li>
              <li>Vous déposez la version signée, l’EVC la vérifie.</li><li>Après validation, le stage commence.</li><li>À la fin, le maître de stage remplit et signe la fiche de notation.</li><li>Vous la déposez avec votre rapport.</li>
            </ol>
          </x-panel>
        @endif
      </div>
    </div>
  @endif
</div>
