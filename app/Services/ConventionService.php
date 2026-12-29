<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Convention;
use App\Models\Formation;
use App\Models\Student;
use App\Models\User;
use App\Notifications\Avis;
use App\Notifications\ConventionASigner;
use App\Support\FormulairePdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * E-convention de stage. L'étudiant remplit, télécharge, fait signer et dépose ; seule l'administration change l'état de validation.
 * Chaque changement est historisé, tracé au journal d'audit et notifié.
 */
class ConventionService
{
    /** Décision de l'administration => [états de départ, état atteint, titre, message obligatoire ?]. */
    public const DECISIONS = [
        'verifier' => [['deposee'], 'verification', 'Vérification commencée', false],
        'corriger' => [['deposee', 'verification'], 'a_corriger', 'Ajustements demandés', true],
        'rejeter' => [['deposee', 'verification'], 'rejetee', 'Convention rejetée', true],
        'valider' => [['deposee', 'verification'], 'validee', 'Convention validée', false],
        'rouvrir' => [['validee', 'rejetee', 'a_corriger'], 'verification', 'Convention remise en vérification', true],
        'reprendre_rapport' => [['rapport_depose'], 'rapport_a_reprendre', 'Rapport à compléter', true],
        'valider_rapport' => [['rapport_depose'], 'terminee', 'Rapport validé, stage validé', false],
        'rouvrir_rapport' => [['terminee'], 'rapport_depose', 'Rapport remis en relecture', true],
    ];

    public static function modele(): string
    {
        return resource_path('documents/convention-de-stage-evc.pdf');
    }

    /** Convention officielle avec les réponses de l'étudiant. */
    public function pdf(Convention $c): string
    {
        $this->numeroter($c);

        return FormulairePdf::remplir(self::modele(), $c->loadMissing('student.user', 'student.promotion', 'formation', 'validator')->champsPdf(), Convention::CHAMPS_AUTO);
    }

    /** Fiche de notation du maître de stage, avec les informations du stage. */
    public function fiche(Convention $c): string
    {
        $this->numeroter($c);
        $champs = $c->loadMissing('student.user', 'student.promotion', 'formation')->champsFiche();

        return FormulairePdf::remplir(resource_path('documents/fiche-de-notation-stage-evc.pdf'), $champs, array_keys($champs));
    }

    /** Numéro officiel, attribué une seule fois, au premier aperçu ou téléchargement du PDF. */
    private function numeroter(Convention $c): void
    {
        if ($c->number) {
            return;
        }
        // Deux étudiants au même instant : le second prend le numéro suivant
        retry(5, fn () => Convention::whereKey($c->id)->whereNull('number')->update(['number' => Convention::nextNumber()]), 50,
            fn ($e) => $e instanceof \Illuminate\Database\UniqueConstraintViolationException);
        $c->refresh();
    }

    /** L'étudiant demande sa convention : le dossier s'ouvre et l'administration est prévenue. */
    public function demander(Student $student, Formation $formation): Convention
    {
        abort_unless($student->formations->contains('id', $formation->id) && $student->stageRequis($formation), 403);
        $c = $student->conventions()->createOrFirst(['formation_id' => $formation->id], ['status' => 'brouillon']);
        if ($c->wasRecentlyCreated) {   // un double clic ne prévient qu'une fois
            $c->setRelation('student', $student)->setRelation('formation', $formation);
            $this->event($c, 'Convention demandée');
            $this->prevenirEquipe($c, 'Demande de convention de stage', $student->name.' demande une convention de stage.', 'Voir la demande');
        }

        return $c;
    }

    /** Enregistre le formulaire (brouillon accepté) d'une convention déjà demandée. */
    public function enregistrer(Student $student, Formation $formation, array $infos): Convention
    {
        abort_unless($student->formations->contains('id', $formation->id) && $student->stageRequis($formation), 403);
        $c = $student->conventions()->firstWhere('formation_id', $formation->id);
        abort_unless($c, 422, 'Demandez d’abord votre convention.');

        return $this->avecVerrou($c, function (Convention $c) use ($infos) {
            $this->exiger($c, Convention::MODIFIABLE, 'infos', 'Votre convention est en cours de traitement : elle ne peut plus être modifiée.');
            $infos = array_map(fn ($v) => trim((string) $v), array_intersect_key($infos, Convention::CHAMPS));
            $date = fn ($v) => \DateTime::createFromFormat('!Y-m-d', $v) && \DateTime::createFromFormat('!Y-m-d', $v)->format('Y-m-d') === $v ? $v : null;
            $c->update(['infos' => $infos, 'company_name' => ($infos['ent_nom'] ?? '') ?: null, 'starts_on' => $date($infos['du'] ?? ''), 'ends_on' => $date($infos['au'] ?? '')]);

            return $c;
        });
    }

    /** Formulaire complet : la convention est prête à télécharger et à faire signer. L'administration est prévenue la première fois. */
    public function finaliser(Convention $convention): Convention
    {
        $premiere = false;
        $c = $this->avecVerrou($convention, function (Convention $c) use (&$premiere) {
            $this->exiger($c, Convention::MODIFIABLE, 'infos', 'Votre convention est en cours de traitement : elle ne peut plus être modifiée.');
            $premiere = $c->filled_at === null;
            $c->update(['filled_at' => $c->filled_at ?? now(), 'status' => $c->status === 'brouillon' ? 'a_signer' : $c->status]);
            if ($premiere) {
                $this->event($c, 'Convention remplie, à faire signer', $c->company_name);
            }

            return $c;
        });
        if ($premiere) {
            $this->prevenirEquipe($c, 'Convention de stage remplie', $c->student->name.' a rempli sa convention de stage avec '.$c->company_name.'. Elle est à faire signer par l’entreprise.', 'Voir la convention');
        }

        return $c;
    }

    /** Envoi à l'entreprise par e-mail (convention et fiche de notation, puis fiche seule une fois la convention validée) ; l'administration le voit dans ses notifications. */
    public function envoyer(Convention $c): void
    {
        $fiche = $c->validated_at !== null && $c->status !== 'terminee';
        if (! $fiche) {
            $this->exiger($c, Convention::MODIFIABLE, 'envoi', 'Votre convention est en cours de traitement : elle ne peut plus être envoyée.');
        }
        $adresse = $c->infos['ent_mail'] ?? '';
        if (! $c->filled_at || ! filter_var($adresse, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['envoi' => 'Remplissez et enregistrez votre convention avant de l’envoyer.']);
        }
        $cle = 'convention-envoi:'.($fiche ? 'fiche:' : '').$c->id;
        if (RateLimiter::tooManyAttempts($cle, 3)) {
            throw ValidationException::withMessages(['envoi' => 'Vous avez déjà fait 3 envois aujourd’hui. Réessayez demain ou téléchargez le PDF.']);
        }
        $pdf = $fiche ? null : $this->pdf($c);
        $notation = $this->fiche($c);
        try {
            Notification::route('mail', $adresse)->notify(new ConventionASigner($c, $pdf, $notation));
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['envoi' => 'L’e-mail n’est pas parti. Téléchargez le PDF et envoyez-le vous-même, ou réessayez plus tard.']);
        }
        RateLimiter::hit($cle, 86400);
        $titre = $fiche ? 'Fiche de notation envoyée à l’entreprise' : 'Convention envoyée à l’entreprise';
        $this->event($c, $titre, $adresse);
        $this->prevenirEquipe($c, $titre, $c->student->name.($fiche ? ' a envoyé la fiche de notation à ' : ' a envoyé sa convention et la fiche de notation à ').$c->company_name.'.', 'Voir la convention', false);
    }

    /** Dépôt de la convention signée par l'entreprise et l'étudiant (première fois, correction ou nouvelle entreprise). */
    public function deposer(Convention $convention, UploadedFile $file): Convention
    {
        $c = $this->avecVerrou($convention, function (Convention $c) use ($file) {
            $this->exiger($c, Convention::DEPOT_CONVENTION, 'fichier', 'Votre convention est en cours de traitement : elle ne peut pas être remplacée pour le moment.');
            $f = $this->ajouterFichier($c, 'signee', $file);
            $c->update(['status' => 'deposee', 'submitted_at' => now(), 'feedback' => null]);
            $this->event($c, $f->version > 1 ? 'Nouvelle version déposée (v'.$f->version.')' : 'Convention signée déposée', $c->company_name);

            return $c;
        });
        $this->prevenirEquipe($c, 'Convention de stage déposée', $c->student->name.' a déposé sa convention signée avec '.$c->company_name.'.', 'Vérifier la convention');

        return $c;
    }

    public function deposerRapport(Convention $convention, UploadedFile $rapport, ?UploadedFile $notation, ?UploadedFile $attestation, ?string $message): Convention
    {
        $c = $this->avecVerrou($convention, function (Convention $c) use ($rapport, $notation, $attestation, $message) {
            $this->exiger($c, Convention::DEPOT_RAPPORT, 'rapport', 'Le rapport ne peut pas être déposé à cette étape.');
            if (! $c->rapportOuvert()) {
                throw ValidationException::withMessages(['rapport' => 'Le dépôt s’ouvre le '.$c->ouvertureDepot()->translatedFormat('j F Y').'.']);
            }
            if (! $notation && ! $c->files()->where('kind', 'notation')->exists()) {
                throw ValidationException::withMessages(['notation' => 'Joignez la fiche de notation signée par votre maître de stage.']);
            }
            $f = $this->ajouterFichier($c, 'rapport', $rapport);
            if ($notation) {
                $this->ajouterFichier($c, 'notation', $notation);
            }
            if ($attestation) {
                $this->ajouterFichier($c, 'attestation', $attestation);
            }
            $c->update(['status' => 'rapport_depose', 'report_submitted_at' => now(), 'feedback' => null]);
            $this->event($c, $f->version > 1 ? 'Nouvelle version du rapport déposée (v'.$f->version.')' : 'Rapport de stage déposé', $message);

            return $c;
        });
        $this->prevenirEquipe($c, 'Rapport de stage déposé', $c->student->name.' a déposé son rapport de stage et sa fiche de notation ('.$c->company_name.').', 'Relire le rapport');

        return $c;
    }

    /** Décision de l'administration : seul chemin qui valide, renvoie ou rejette une convention ou un rapport. */
    public function decider(Convention $convention, string $decision, ?string $message = null, array $notes = []): Convention
    {
        abort_unless(auth()->user()?->can('admin.certificats') && isset(self::DECISIONS[$decision]), 403);
        [$from, $to, $title, $required] = self::DECISIONS[$decision];
        $message = trim((string) $message) ?: null;
        if ($required && ! $message) {
            throw ValidationException::withMessages(['message' => 'Écrivez un message : l’étudiant doit comprendre votre décision.']);
        }
        if ($decision === 'valider_rapport') {
            $notes = \Illuminate\Support\Facades\Validator::make(['notes' => $notes],
                collect(Convention::BAREME)->mapWithKeys(fn ($b, $k) => ['notes.'.$k => 'required|integer|min:0|max:'.$b[1]])->all(),
                ['required' => 'À reporter.', 'integer' => 'Nombre entier.', 'min' => 'Entre 0 et le maximum.', 'max' => ':max au maximum.'])->validate()['notes'];
            $notes = array_map('intval', array_replace(array_fill_keys(array_keys(Convention::BAREME), 0), $notes));
        }
        $c = $this->avecVerrou($convention, function (Convention $c) use ($from, $to, $title, $message, $decision, $notes) {
            $this->exiger($c, $from, 'message', 'L’état de cette convention a changé entre-temps. La page est à jour, vérifiez avant de décider.');
            $data = ['status' => $to, 'feedback' => $message];
            $data += match ($decision) {
                'valider' => ['validated_at' => now(), 'validated_by' => auth()->id(), 'number' => $c->number ?? Convention::nextNumber()],
                'rouvrir' => ['validated_at' => null, 'validated_by' => null, 'report_open_at' => null],
                'valider_rapport' => ['completed_at' => now(), 'notation' => $notes],
                'rouvrir_rapport' => ['completed_at' => null],
                default => [],
            };
            $c->update($data);
            $this->event($c, $title.($decision === 'valider_rapport' ? ' : '.$c->note().' / 100' : ''), $message);

            return $c;
        });
        AuditLog::record('E-convention : '.mb_strtolower($title), $c->student->matricule.' — '.$c->formation->code.($c->number ? ' — '.$c->number : ''));
        $this->prevenirEtudiant($c, $decision, $message);

        return $c;
    }

    /** Stage terminé plus tôt : l'administration ouvre le dépôt du rapport et de la fiche sans attendre la date prévue. */
    public function ouvrirDepot(Convention $convention): Convention
    {
        abort_unless(auth()->user()?->can('admin.certificats'), 403);
        $c = $this->avecVerrou($convention, function (Convention $c) {
            $this->exiger($c, ['validee'], 'message', 'L’état de cette convention a changé entre-temps. La page est à jour, vérifiez avant de décider.');
            if ($c->report_open_at === null) {
                $c->update(['report_open_at' => now()]);
                $this->event($c, 'Dépôt du rapport et de la fiche ouvert');
            }

            return $c;
        });
        if ($c->wasChanged('report_open_at')) {
            AuditLog::record('E-convention : dépôt du rapport ouvert', $c->student->matricule.' — '.$c->formation->code.' — '.$c->number);
            $c->student->user->notify(new Avis('Déposez votre rapport de stage', 'L’EVC a ouvert le dépôt : vous pouvez déposer votre rapport et votre fiche de notation signée.', route('etudiant.convention'), 'fa-file-contract', 'warn', true));
        }

        return $c;
    }

    /** Dispense de stage décidée par l'administration (motif conservé). */
    public function dispenser(Student $student, Formation $formation, string $motif): Convention
    {
        abort_unless(auth()->user()?->can('admin.certificats') && $student->formations->contains('id', $formation->id), 403);
        $c = $student->conventions()->createOrFirst(['formation_id' => $formation->id], ['status' => 'brouillon']);
        $c = $this->avecVerrou($c, function (Convention $c) use ($motif) {
            $this->exiger($c, Convention::MODIFIABLE, 'motif', 'Cette convention est déjà en cours : traitez-la avant d’accorder une dispense.');
            $c->update(['status' => 'dispense', 'feedback' => $motif, 'completed_at' => now()]);
            $this->event($c, 'Dispense de stage accordée', $motif);

            return $c;
        });
        AuditLog::record('E-convention : dispense de stage', $student->matricule.' — '.$formation->code.' — '.$motif);
        $student->user->notify(new Avis('Dispense de stage', 'L’EVC vous dispense de stage pour votre formation '.$formation->name.'.', route('etudiant.convention'), 'fa-file-circle-check', 'ok', true));

        return $c;
    }

    public function annulerDispense(Convention $convention): Convention
    {
        abort_unless(auth()->user()?->can('admin.certificats'), 403);
        $c = $this->avecVerrou($convention, function (Convention $c) {
            $this->exiger($c, ['dispense'], 'message', 'Cette dispense a déjà été annulée.');
            $c->update(['status' => $c->filled_at ? 'a_signer' : 'brouillon', 'feedback' => null, 'completed_at' => null]);
            $this->event($c, 'Dispense de stage annulée');

            return $c;
        });
        AuditLog::record('E-convention : dispense annulée', $c->student->matricule.' — '.$c->formation->code);
        $c->student->user->notify(new Avis('Stage à effectuer', 'Votre dispense de stage est annulée : votre convention est à remplir, à faire signer et à déposer.', route('etudiant.convention'), 'fa-file-contract', 'warn', true));

        return $c;
    }

    /* ---------- Interne ---------- */

    private function avecVerrou(Convention $convention, \Closure $action): Convention
    {
        return DB::transaction(fn () => $action(Convention::with('student.user', 'formation')->lockForUpdate()->findOrFail($convention->id)));
    }

    private function exiger(Convention $c, array $etats, string $champ, string $message): void
    {
        if (! in_array($c->status, $etats, true)) {
            throw ValidationException::withMessages([$champ => $message]);
        }
    }

    private function ajouterFichier(Convention $c, string $kind, UploadedFile $file)
    {
        return $c->files()->create(['kind' => $kind, 'version' => (int) $c->files()->where('kind', $kind)->max('version') + 1,
            'path' => $file->store('conventions/'.$c->student_id, 'local'), 'original_name' => $file->getClientOriginalName(), 'size' => $file->getSize()]);
    }

    private function event(Convention $c, string $title, ?string $message = null): void
    {
        $c->events()->create(['user_id' => auth()->id(), 'status' => $c->status, 'title' => $title, 'message' => $message]);
    }

    private function details(Convention $c): array
    {
        return array_filter(['Convention n°' => $c->number, 'Entreprise' => $c->company_name,
            'Stage' => $c->starts_on ? 'du '.$c->starts_on->translatedFormat('j F Y').' au '.$c->ends_on->translatedFormat('j F Y') : null]);
    }

    private function prevenirEquipe(Convention $c, string $titre, string $texte, string $action, bool $mail = true): void
    {
        User::permission('admin.certificats')->get()->each->notify(new Avis($titre, $texte, route('admin.convention', $c), 'fa-file-contract', 'info', $mail, mailData: [
            'titre' => $titre, 'categorie' => 'E-CONVENTION', 'introduction' => $texte, 'libelleMiseEnAvant' => 'ÉTUDIANT', 'miseEnAvant' => $c->student->name,
            'details' => ['Matricule' => $c->student->matricule, 'Formation' => $c->formation->name] + $this->details($c), 'actionLabel' => $action]));
    }

    private function prevenirEtudiant(Convention $c, string $decision, ?string $message): void
    {
        [$titre, $texte, $ton, $action] = match ($decision) {
            'verifier' => ['Convention en vérification', 'L’EVC vérifie votre convention de stage avec '.$c->company_name.'.', 'info', 'Suivre ma convention'],
            'corriger' => ['Convention à ajuster', 'L’EVC vous demande des ajustements avant de valider votre convention de stage.', 'warn', 'Corriger ma convention'],
            'rejeter' => ['Convention rejetée', 'L’EVC n’a pas accepté votre convention de stage avec '.$c->company_name.'. Vous pouvez en déposer une nouvelle.', 'bad', 'Déposer une nouvelle convention'],
            'valider' => ['Convention validée', 'Votre convention de stage avec '.$c->company_name.' est validée, signée et cachetée par l’EVC. Votre stage commence le '.max($c->starts_on, now()->startOfDay())->translatedFormat('j F Y').'.', 'ok', 'Voir ma convention'],
            'rouvrir' => ['Convention remise en vérification', 'L’EVC vérifie à nouveau votre convention de stage.', 'warn', 'Suivre ma convention'],
            'reprendre_rapport' => ['Rapport de stage à compléter', 'L’EVC a relu votre rapport de stage et vous demande de le compléter.', 'warn', 'Compléter mon rapport'],
            'valider_rapport' => ['Stage validé', 'Votre rapport est validé, avec la note de '.$c->note().' / 100. La condition de stage est remplie pour votre certification.', 'ok', 'Voir mon certificat'],
            'rouvrir_rapport' => ['Rapport remis en relecture', 'L’EVC relit à nouveau votre rapport de stage.', 'warn', 'Suivre ma convention'],
        };
        $c->student->user->notify(new Avis($titre, $texte.($message ? ' '.$message : ''), route($decision === 'valider_rapport' ? 'etudiant.certificat' : 'etudiant.convention'),
            'fa-file-contract', $ton, $decision !== 'verifier', mailData: [
                'titre' => $titre, 'categorie' => 'VOTRE STAGE', 'introduction' => $texte, 'libelleMiseEnAvant' => 'FORMATION', 'miseEnAvant' => $c->formation->name,
                'details' => $this->details($c) + array_filter(['Message de l’EVC' => $message]), 'actionLabel' => $action]));
    }
}
