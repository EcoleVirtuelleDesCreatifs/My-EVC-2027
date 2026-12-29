@php
  use App\Models\Convention as M;
  $st = $c->status ?? 'brouillon';
  [$label, $tone] = M::label($c);
  $modifiable = in_array($st, M::MODIFIABLE, true);
  $formulaire = $f && $modifiable && ($st === 'brouillon' || $modifier);
  $depot = $c && $c->filled_at && in_array($st, M::DEPOT_CONVENTION, true) && ! $formulaire;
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

    <div class="u-grid u-2-1 align-items-start">
      <div class="stack">
        {{-- Où en est la convention --}}
        @if ($st === 'verification')
          <div class="alert-strip as-info"><i class="fa-solid fa-magnifying-glass"></i><span><b class="at">L’EVC vérifie votre convention</b>Vous serez prévenu par e-mail dès la décision. Attendez la validation avant de commencer votre stage.</span></div>
        @elseif ($st === 'deposee')
          <div class="alert-strip as-info"><i class="fa-solid fa-hourglass-half"></i><span><b class="at">Convention bien reçue</b>L’EVC va la vérifier. Le stage commence seulement après la validation.</span></div>
        @elseif ($st === 'validee' && ! $c->stageTermine())
          <div class="alert-strip as-ok"><i class="fa-solid fa-briefcase"></i><span><b class="at">{{ $c->stageCommence() ? 'Votre stage est en cours' : 'Vous pouvez commencer votre stage le '.$c->starts_on->translatedFormat('j F Y') }}</b>Tenez votre journal de bord : il vous servira pour le rapport, à déposer ici à partir du {{ $c->ends_on->translatedFormat('j F Y') }}.</span></div>
        @elseif ($st === 'terminee')
          <div class="alert-strip as-ok"><i class="fa-solid fa-award"></i><span><b class="at">Stage validé</b>La condition de stage est remplie pour votre certification. <a class="link-evc" href="{{ route('etudiant.certificat') }}" wire:navigate>Voir mes conditions de certification</a></span></div>
        @endif

        {{-- 1. Remplir --}}
        @if ($formulaire)
          <x-panel title="Remplir ma convention" sub="Vos réponses s’inscrivent directement dans le PDF officiel.">
            <x-slot:tools><span class="small muted" aria-live="polite"><span wire:loading wire:target="infos"><i class="fa-solid fa-spinner fa-spin me-1"></i>Enregistrement…</span><span wire:loading.remove wire:target="infos">@if ($enregistre)<i class="fa-solid fa-circle-check text-success me-1"></i>Enregistré à {{ $enregistre }}@endif</span></span></x-slot:tools>
            <form wire:submit="telecharger" class="cv-form" novalidate>
              <div class="cv-prog"><x-bar :pct="$total ? $remplis / $total * 100 : 0" tone="ok" /><span class="small muted">{{ $remplis }} / {{ $total }} champs obligatoires</span></div>
              <fieldset><legend>Vous</legend>
                <div class="cv-fix"><span>{{ $s->user->name }}</span><span>{{ $f->name }}</span>@if ($s->promotion)<span>{{ $s->promotion->name }}</span>@endif</div>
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
                <button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="telecharger"><i class="fa-solid fa-file-arrow-down"></i>Télécharger ma convention</button>
                @if ($c)<a class="btn btn-ghost" href="{{ route('pdf.convention.remplie', ['convention' => $c, 'voir' => 1]) }}" target="_blank" rel="noopener"><i class="fa-solid fa-eye"></i>Aperçu du PDF</a>@endif
                @if ($modifier)<button type="button" class="btn btn-quiet" wire:click="$set('modifier', false)">Fermer</button>@endif
              </div>
            </form>
          </x-panel>
        @endif

        {{-- 2. Faire signer, puis déposer --}}
        @if ($depot)
          @if ($st !== 'deposee')
            <x-panel :title="$st === 'rejetee' ? 'Préparer une nouvelle convention' : 'Faire signer ma convention'">
              <p class="small muted">Téléchargez le PDF, envoyez-le à l’entreprise pour signature et cachet, puis déposez ici la version signée.</p>
              @php($mail = 'mailto:'.($c->infos['ent_mail'] ?? '').'?subject='.rawurlencode('Convention de stage EVC : '.$s->user->name).'&body='.rawurlencode("Bonjour,\n\nJe vous envoie ma convention de stage de l’École Virtuelle des Créatifs (EVC), du ".$c->starts_on?->format('d/m/Y').' au '.$c->ends_on?->format('d/m/Y').". Le document est en pièce jointe.\n\nMerci de vérifier les informations, de signer et cacheter la page 3, puis de me renvoyer le PDF. L’EVC validera ensuite la convention avant le début du stage.\n\nCordialement,\n".$s->user->name))
              <div class="cv-actions">
                <a class="btn {{ $st === 'a_signer' ? 'btn-primary' : 'btn-ghost' }}" href="{{ route('pdf.convention.remplie', $c) }}"><i class="fa-solid fa-file-arrow-down"></i>Télécharger le PDF</a>
                <a class="btn btn-ghost" href="{{ $mail }}"><i class="fa-solid fa-envelope"></i>Écrire à l’entreprise</a>
                <button type="button" class="btn btn-ghost" wire:click="$set('modifier', true)"><i class="fa-solid fa-pen"></i>Modifier mes réponses</button>
              </div>
              <p class="small muted mb-0 mt-2">Joignez le PDF à votre e-mail. Si vous modifiez vos réponses, téléchargez-le à nouveau et refaites-le signer.</p>
            </x-panel>
          @endif
          <x-panel :title="$st === 'deposee' ? 'Remplacer le fichier déposé' : 'Déposer la convention signée'" sub="PDF, JPG ou PNG · 20 Mo max.">
            <form wire:submit="deposer" class="d-flex flex-column gap-3">
              <div><label class="form-label" for="cvFile">Convention signée par l’entreprise et par vous</label>
                <input type="file" id="cvFile" class="form-control @error('fichier') is-invalid @enderror" wire:model="fichier" accept=".pdf,.jpg,.jpeg,.png">
                <div wire:loading wire:target="fichier" class="small muted mt-1"><i class="fa-solid fa-spinner fa-spin me-1"></i>Envoi du fichier…</div>
                @error('fichier')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
              <div><div class="form-check"><input class="form-check-input" type="checkbox" id="cvLu" wire:model="approuve"><label class="form-check-label small" for="cvLu">J’ai lu et j’approuve cette convention. Mon dépôt vaut lecture, approbation et signature.</label></div>
                @error('approuve')<div class="small text-danger">{{ $message }}</div>@enderror</div>
              <div><button class="btn {{ in_array($st, ['a_signer', 'deposee'], true) ? 'btn-ghost' : 'btn-primary' }}" type="submit" wire:loading.attr="disabled" wire:target="deposer,fichier"><i class="fa-solid fa-cloud-arrow-up"></i>Déposer ma convention</button></div>
            </form>
          </x-panel>
        @endif

        {{-- 3. Rapport --}}
        @if ($c?->rapportOuvert())
          <x-panel :title="$st === 'rapport_depose' ? 'Remplacer mon rapport' : 'Déposer mon rapport de stage'" sub="PDF, Word ou OpenDocument · 20 Mo max.">
            <form wire:submit="deposerRapport" class="d-flex flex-column gap-3">
              <div><label class="form-label" for="cvRap">Rapport de stage</label><input type="file" id="cvRap" class="form-control @error('rapport') is-invalid @enderror" wire:model="rapport" accept=".pdf,.doc,.docx,.odt">@error('rapport')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
              <div><label class="form-label" for="cvAtt">Attestation de fin de stage <span class="small muted">(remise par l’entreprise, facultatif)</span></label><input type="file" id="cvAtt" class="form-control @error('attestation') is-invalid @enderror" wire:model="attestation" accept=".pdf,.jpg,.jpeg,.png">@error('attestation')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
              <div><label class="form-label" for="cvMsg">Message pour l’EVC <span class="small muted">(facultatif)</span></label><textarea id="cvMsg" class="form-control" rows="2" wire:model="message"></textarea></div>
              <div wire:loading wire:target="rapport,attestation" class="small muted"><i class="fa-solid fa-spinner fa-spin me-1"></i>Envoi du fichier…</div>
              <div><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="deposerRapport,rapport,attestation"><i class="fa-solid fa-cloud-arrow-up"></i>Déposer mon rapport</button></div>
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
              <li>Vous remplissez la convention ici.</li><li>Vous téléchargez le PDF et l’envoyez à l’entreprise.</li><li>L’entreprise signe et vous le renvoie.</li>
              <li>Vous le déposez, l’EVC le vérifie.</li><li>Après validation, le stage commence.</li><li>À la fin, vous déposez votre rapport.</li>
            </ol>
          </x-panel>
        @endif
      </div>
    </div>
  @endif
</div>
