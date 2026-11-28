<?php

namespace App\Console\Commands;

use App\Models\Assignment;
use App\Models\Formation;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Promotion;
use App\Models\Student;
use App\Models\Submission;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Import des données de l'ancienne plateforme (dump ecole1921301) : comptes étudiants,
 * inscriptions, échéanciers, paiements validés, travaux rendus et portfolios.
 * Idempotent : un second passage ne crée aucun doublon. Aucun e-mail ni notification n'est envoyé.
 */
class ImportLegacy extends Command
{
    protected $signature = 'evc:import-legacy {--database=evc_import_legacy : Nom de la base MySQL contenant le dump} {--dry : Simulation sans écriture}';

    protected $description = 'Importer comptes étudiants, travaux, paiements et projets depuis l’ancienne base EVC.';

    private const LEVELS = ['aucune_notion' => 'Débutant', 'quelques_notions' => 'Intermédiaire', 'me_perfectionner' => 'Avancé'];

    private const METHODS = ['orange_money' => 'Orange Money', 'mtn_mobile' => 'MTN MoMo', 'moov_money' => 'Moov Money',
        'wave' => 'Wave', 'carte_bancaire' => 'Virement bancaire', 'cinetpay' => 'Virement bancaire'];

    private array $stats = ['users' => 0, 'students' => 0, 'enrollments' => 0, 'schedules' => 0, 'payments' => 0,
        'projects' => 0, 'assignments' => 0, 'submissions' => 0, 'files' => 0];

    private array $warnings = [];

    /** @var array<int, int> ancien user_id => nouveau student_id */
    private array $studentByOldUser = [];

    /** @var array<string, int> ancien e-mail => nouveau student_id */
    private array $studentByEmail = [];

    public function handle(): int
    {
        $legacy = $this->option('database');
        config(['database.connections.legacy' => array_merge(config('database.connections.mysql'), ['database' => $legacy])]);
        DB::purge('legacy');

        try {
            DB::connection('legacy')->selectOne('SELECT 1');
        } catch (\Throwable) {
            $this->error("Base « {$legacy} » inaccessible. Importez d'abord le dump : mysql -u root {$legacy} < dump.sql");

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry');
        try {
            DB::transaction(function () use ($dry) {
                $this->importStudents();
                $this->importCandidatures();
                $this->importPayments();
                $this->importExpenses();
                $this->importNews();
                $this->importWorks('tp', 'tp_files', 'tp_id', 'Travail pratique');
                $this->importWorks('design_projects', null, 'id', 'Projet encadré');
                $this->importWorks('projects', 'project_images', 'project_id', 'Projet personnel');
                if ($dry) {
                    throw new \RuntimeException('dry-run');
                }
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== 'dry-run') {
                throw $e;
            }
        }
        if ($dry) {
            $this->warn('Simulation : rien n\'a été écrit.');
        } else {
            AuditLog::record('Import ancienne plateforme', json_encode($this->stats));
        }

        $this->table(['Données', 'Créées'], collect($this->stats)->map(fn ($v, $k) => [$k, $v])->values()->all());
        foreach ($this->warnings as $w) {
            $this->warn($w);
        }

        return self::SUCCESS;
    }

    private function legacy(string $table)
    {
        return DB::connection('legacy')->table($table);
    }

    /** Anciennes formations textuelles / spécialisations => codes des nouvelles formations. */
    private function formationsFor(?string $specialization, ?string $program)
    {
        $spec = $specialization ?? '';
        $prog = Str::lower((string) $program);
        if ($spec === 'design_cm' || str_contains($prog, 'community management') && str_contains($prog, 'design')) {
            return Formation::whereIn('code', ['DG', 'CM'])->get();
        }
        $code = match (true) {
            $spec === 'community_management' || str_contains($prog, 'community') => 'CM',
            $spec === 'gestion_informatique' || str_contains($prog, 'gestion') => 'GIA',
            $spec === 'intelligence_artificielle' => 'GIA',
            default => 'DG',
        };

        return Formation::where('code', $code)->get();
    }

    private function importStudents(): void
    {
        $promotion = Promotion::orderByDesc('starts_on')->first();
        $rows = $this->legacy('students as s')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->select('s.*', 'u.id as old_user_id', 'u.name as user_name', 'u.email as user_email', 'u.password as user_password', 'u.email_verified_at')
            ->orderBy('s.id')->get();

        foreach ($rows as $r) {
            $email = Str::lower(trim((string) ($r->user_email ?: $r->email)));
            if ($email === '') {
                $this->warnings[] = "Étudiant #{$r->id} ({$r->first_name} {$r->last_name}) sans e-mail : ignoré.";

                continue;
            }
            $user = User::where('email', $email)->first();
            if (! $user) {
                $user = User::create([
                    'name' => trim($r->user_name ?: $r->first_name.' '.$r->last_name) ?: $email,
                    'email' => $email,
                    'password' => $r->user_password ?: bcrypt(Str::random(16)),
                    'phone' => $this->phone($r->whatsapp ?: $r->phone),
                    'status' => 'actif', 'email_verified_at' => $r->email_verified_at,
                    'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
                ]);
                if ($user->roles()->doesntExist()) {
                    try {
                        $user->assignRole('etudiant');
                    } catch (\Throwable) {
                    }
                }
                $this->stats['users']++;
            }

            $student = Student::where('user_id', $user->id)->first()
                ?? Student::where('matricule', substr((string) $r->student_id, 0, 20))->first();
            $status = match ($r->status) {
                'active' => 'actif', 'graduated' => 'certifie', default => 'suspendu',
            };
            if (! $student) {
                $student = Student::create([
                    'user_id' => $user->id,
                    'matricule' => substr((string) $r->student_id, 0, 20) ?: $this->matricule(),
                    'birth_date' => $r->date_of_birth, 'gender' => $r->gender,
                    'country' => $r->country, 'city' => $r->city,
                    'level' => self::LEVELS[$r->level] ?? 'Débutant',
                    'status' => $status,
                    'access_until' => $r->expiration_date ? date('Y-m-d', strtotime($r->expiration_date)) : null,
                    'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
                ]);
                $this->stats['students']++;
            }
            if ($user->status !== 'suspendu' && $status !== 'actif') {
                $user->update(['status' => $status === 'actif' ? 'actif' : 'suspendu']);
            }

            $this->studentByOldUser[(int) $r->user_id] = $student->id;
            $this->studentByEmail[$email] = $student->id;
            $this->enroll($student, $this->formationsFor($r->specialization, $r->program), $promotion, $r->created_at);
        }
    }

    private function enroll(Student $student, $formations, ?Promotion $promotion, ?string $start): void
    {
        foreach ($formations as $formation) {
            if (! $student->enrollments()->where('formation_id', $formation->id)->exists()) {
                $student->enrollments()->create([
                    'formation_id' => $formation->id, 'promotion_id' => $promotion?->id,
                    'mode' => 'En ligne', 'status' => $student->status === 'certifie' ? 'terminee' : 'en_cours', 'created_at' => $start,
                ]);
                $this->stats['enrollments']++;
            }
            if (! $student->schedules()->where('formation_id', $formation->id)->exists()) {
                $debut = $start ? \Illuminate\Support\Carbon::parse($start) : now();
                $student->schedules()->create(['formation_id' => $formation->id, 'label' => 'Acompte '.$formation->code,
                    'amount' => $formation->deposit, 'due_on' => $debut->toDateString(), 'created_at' => $start]);
                $student->schedules()->create(['formation_id' => $formation->id, 'label' => 'Solde '.$formation->code,
                    'amount' => max(0, $formation->price - $formation->deposit),
                    'due_on' => $debut->copy()->addDays($formation->balance_after_days)->toDateString(), 'created_at' => $start]);
                $this->stats['schedules'] += 2;
            }
        }
    }

    /** Préinscriptions de l'ancien site → candidatures, avec rattachement au compte étudiant par e-mail. */
    private function importCandidatures(): void
    {
        $counter = [];
        $codes = [
            'design_graphique' => ['DG'], 'community_management' => ['CM'], 'gestion_informatique' => ['GIA'],
            'intelligence_artificielle' => ['GIA'], 'design_graphique_community_management' => ['DG', 'CM'],
            'design_graphique_community_manager' => ['DG', 'CM'], 'design_cm' => ['DG', 'CM'],
        ];
        $stages = ['Actif' => 'activee', 'paid' => 'paiement', 'accepted' => 'eligible',
            'en cours' => 'recue', 'pending' => 'recue', 'rejected' => 'refusee'];
        $paysFormations = [
            'design_graphique' => 'Infographie & Design Graphique', 'community_management' => 'Community & Social Media Management',
            'gestion_informatique' => 'Bureautique et informatique', 'intelligence_artificielle' => 'Bureautique et informatique',
            'design_graphique_community_management' => 'Infographie & Design Graphique + Community management',
            'design_graphique_community_manager' => 'Infographie & Design Graphique + Community management',
            'design_cm' => 'Infographie & Design Graphique + Community management',
        ];

        foreach ($this->legacy('pre_registrations')->orderBy('created_at')->get() as $r) {
            $email = Str::lower(trim((string) $r->email));
            $existing = \App\Models\Candidature::where('email', $email)->first();
            $studentId = $this->studentByEmail[$email]
                ?? \App\Models\Student::whereHas('user', fn ($q) => $q->where('email', $email))->value('id');

            if ($existing) {
                if ($studentId && ! $existing->student_id) {
                    $existing->update(['student_id' => $studentId]);
                }

                continue;
            }

            $year = date('Y', strtotime($r->created_at ?: 'now'));
            $counter[$year] = ($counter[$year]
                ?? (int) (\App\Models\Candidature::where('reference', 'like', "PRE-{$year}-%")->max(\DB::raw("CAST(SUBSTRING(reference, 10) AS UNSIGNED)")) ?: 0)) + 1;
            $reference = sprintf('PRE-%s-%04d', $year, $counter[$year]);

            $candidature = \App\Models\Candidature::create([
                'reference' => $reference,
                'first_name' => trim((string) $r->prenom) ?: 'Candidat',
                'last_name' => trim((string) $r->nom) ?: $email,
                'email' => $email, 'phone' => $this->phone($r->whatsapp) ?? '-',
                'country' => $r->pays, 'city' => $r->ville,
                'formations' => $codes[$r->choix_formation] ?? ['DG'],
                'mode' => 'En ligne',
                'stage' => $stages[$r->status] ?? 'recue',
                'student_id' => $studentId,
                'notes' => 'Import ancienne plateforme — préinscription #'.$r->id,
                'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
                'answers' => array_filter([
                    'Formations' => [$paysFormations[$r->choix_formation] ?? $r->choix_formation],
                    'Modalité' => ['En ligne'],
                    'Disponibilités' => [$r->disponibilite],
                    'Genre' => [$r->sexe === 'H' ? 'Homme' : ($r->sexe === 'F' ? 'Femme' : null)],
                    'Date de naissance' => [$r->date_naissance],
                    'Nationalité' => [$r->nationalite],
                    'Niveau d\'études' => [$r->niveau_etude],
                    'Domaine d\'études' => [$r->domaine_etude],
                    'Niveau dans le domaine' => [$r->niveau_dans_formation],
                    'Compétences' => [$r->competences],
                    'Ordinateur' => [$r->has_computer ? 'Oui' : 'Non'],
                    'Smartphone' => [$r->has_smartphone ? 'Oui' : 'Non'],
                    'Motivation' => [$r->motivation],
                    'Programme' => [$r->programme],
                    'Source' => [$r->how_known],
                    'Date souhaitée d\'inscription et de paiement' => [$r->date_inscription_souhaitee],
                    'Remise accordée' => [$r->discount_amount ? number_format($r->discount_amount, 0, ',', ' ').' FCFA' : null],
                ], fn ($v) => ! empty(array_filter($v, fn ($x) => $x !== null && $x !== ''))),
            ]);
            if ($r->photo) {
                $candidature->files()->create(['label' => 'Photo d\'identité', 'path' => $r->photo,
                    'original_name' => basename($r->photo), 'size' => 0, 'created_at' => $r->created_at]);
            }
            $this->stats['candidatures'] = ($this->stats['candidatures'] ?? 0) + 1;
        }
    }

    /** Dépenses comptabilisées dans l'ancienne caisse → expenses. Les recettes « Scolarité » sont ignorées : déjà importées comme paiements étudiants. */
    private function importExpenses(): void
    {
        $categories = [
            'Salaires' => 'Salaires et honoraires', 'Logiciels' => 'Internet, logiciels et abonnements',
            'Marketing' => 'Marketing et publicité', 'Matériel' => 'Matériel et équipement',
            'Impôts' => 'Impôts, taxes et frais bancaires', 'Loyer' => 'Loyer et charges',
            'Transport' => 'Transport et déplacements', 'Fournitures' => 'Fournitures et impressions',
            'Événements' => 'Événements et cérémonies', 'Divers' => 'Divers',
        ];

        foreach ($this->legacy('accounting_transactions')->where('type', 'expense')->orderBy('date')->get() as $r) {
            $note = trim(implode(' — ', array_filter(['Import ancienne plateforme', $r->description, $r->training_module ? 'Module : '.$r->training_module : null])));
            $dupe = \App\Models\Expense::where('spent_on', $r->date)->where('amount', (int) round($r->amount))
                ->where('label', Str::limit($r->title, 250, ''))->exists();
            if ($dupe) {
                continue;
            }
            \App\Models\Expense::create([
                'spent_on' => $r->date, 'label' => Str::limit($r->title, 250, ''),
                'category' => $categories[$r->category] ?? 'Divers',
                'amount' => (int) round($r->amount),
                'method' => $r->payment_method === 'Virement' ? 'Virement bancaire' : ($r->payment_method ?: 'Espèces'),
                'beneficiary' => $r->student_name, 'reference' => Str::limit($r->reference, 60, ''),
                'note' => $note, 'receipt_path' => $r->proof_path,
                'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
            ]);
            $this->stats['expenses'] = ($this->stats['expenses'] ?? 0) + 1;
        }
    }

    /** Articles de l'ancien site → news : titre, contenu, couverture, catégorie, lecteurs et date de publication conservés. */
    private function importNews(): void
    {
        $categories = ['general' => 'Vie de l\'école', 'formation' => 'Vie de l\'école', 'evenement' => 'Événements',
            'partenariat' => 'Partenariats', 'succes' => 'Réussites'];

        foreach ($this->legacy('actualites')->orderBy('id')->get() as $r) {
            $slug = Str::limit($r->slug, 250, '') ?: Str::slug($r->title);
            if (\App\Models\News::where('slug', $slug)->orWhere('title', $r->title)->exists()) {
                continue;
            }
            $content = preg_replace('/<div class="host-[^"]*"[^>]*>.*?<\/div>/s', '', (string) $r->content);
            \App\Models\News::create([
                'slug' => $slug, 'title' => Str::limit($r->title, 250, ''),
                'category' => $categories[$r->category] ?? 'Vie de l\'école',
                'excerpt' => Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $r->excerpt))), 397, '…'),
                'cover' => $r->cover_image ?: 'assets/site/img/placeholder.jpg',
                'body' => $content, 'featured' => (bool) $r->is_featured,
                'views' => (int) $r->views_count,
                'published_at' => $r->status === 'published' ? ($r->published_at ?? $r->created_at) : null,
                'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
            ]);
            $this->stats['news'] = ($this->stats['news'] ?? 0) + 1;
        }
    }

    private function importPayments(): void
    {
        $rows = $this->legacy('payments as p')
            ->join('pre_registrations as pr', 'pr.id', '=', 'p.pre_registration_id')
            ->where('p.status', 'completed')
            ->select('p.*', 'pr.email as pr_email', 'pr.choix_formation')->orderBy('p.paid_at')->get();

        foreach ($rows as $r) {
            $email = Str::lower(trim((string) $r->pr_email));
            $studentId = $this->studentByEmail[$email]
                ?? Student::whereHas('user', fn ($q) => $q->where('email', $email))->value('id');
            if (! $studentId) {
                $this->warnings[] = "Paiement #{$r->id} ({$r->amount} FCFA, {$r->payer_name}) : aucun étudiant pour {$email}.";

                continue;
            }
            $ref = 'import-'.$r->payment_reference;
            if (Payment::where('transaction_ref', $ref)->exists()) {
                continue;
            }
            $payment = Payment::create([
                'receipt_number' => Payment::nextReceiptNumber(), 'student_id' => $studentId,
                'payment_schedule_id' => Student::find($studentId)->nextSchedule()?->id,
                'amount' => (int) round($r->amount),
                'method' => self::METHODS[$r->payment_method] ?? 'Espèces',
                'transaction_ref' => $ref,
                'paid_on' => $r->paid_at ? date('Y-m-d', strtotime($r->paid_at)) : date('Y-m-d', strtotime($r->created_at)),
                'note' => 'Import ancienne plateforme'.($r->payer_name ? ' — '.$r->payer_name : ''),
                'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
            ]);
            Student::find($studentId)->refreshAllocation();
            $this->stats['payments']++;
        }
    }

    /**
     * Travaux rendus (tp, design_projects) et œuvres de portfolio (projects).
     * Un projet est dédupliqué par titre + formation ; un second rendu du même titre
     * pour le même étudiant crée un projet suffixé (contrainte unique projet/étudiant).
     */
    private function importWorks(string $table, ?string $fileTable, string $fileKey, string $typeLabel): void
    {
        $filesByParent = $fileTable
            ? $this->legacy($fileTable)->orderBy('id')->get()->groupBy($fileKey)
            : collect();

        foreach ($this->legacy($table)->orderBy('id')->get() as $r) {
            $studentId = $this->studentByOldUser[(int) $r->user_id] ?? null;
            if (! $studentId) {
                $this->warnings[] = "{$table} #{$r->id} : user_id {$r->user_id} sans étudiant importé.";

                continue;
            }
            $student = Student::find($studentId);
            $formation = $student->formations->first() ?? Formation::first();
            if (Assignment::where('student_id', $studentId)->where('created_at', $r->created_at)
                ->whereHas('project', fn ($q) => $q->where('type', $typeLabel))->exists()) {
                continue;
            }
            $title = trim(preg_replace('/\s+/', ' ', strip_tags((string) $r->title))) ?: 'Travail sans titre';
            $brief = trim(strip_tags((string) ($r->description ?? ''))) ?: 'Travail importé de la session précédente.';
            $baseKey = mb_strtolower(Str::limit($title, 150, '')).'|'.$formation->id.'|'.$typeLabel;

            $project = null;
            for ($n = 0; ; $n++) {
                $key = $n === 0 ? $baseKey : $baseKey.'#'.$n;
                $project = $this->projects[$key] ??= Project::create([
                    'formation_id' => $formation->id,
                    'title' => Str::limit($n === 0 ? $title : $title.' ('.($n + 1).')', 250, ''),
                    'type' => $typeLabel, 'brief' => $brief, 'brief_format' => 'text',
                    'published' => 0, 'created_at' => $r->created_at,
                ]);
                if ($project->wasRecentlyCreated) {
                    $this->stats['projects']++;
                }
                if (! Assignment::where('project_id', $project->id)->where('student_id', $studentId)->exists()) {
                    break;
                }
            }

            $status = match ($r->status) {
                'validated', 'valide', 'termine' => 'valide',
                'rejected', 'rejete' => 'reprendre',
                default => 'soumis',
            };
            $assignment = Assignment::create([
                'project_id' => $project->id, 'student_id' => $studentId,
                'due_on' => $r->validated_at ?? $r->deadline ?? $r->created_at ?? now(),
                'status' => $status, 'submitted_at' => $r->created_at,
                'validated_at' => $status === 'valide' ? ($r->validated_at ?? $r->updated_at) : null,
                'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
            ]);
            $this->stats['assignments']++;

            $link = $r->link ?? null;
            $submission = Submission::create(['assignment_id' => $assignment->id,
                'links' => $link ? [$link] : null, 'created_at' => $r->created_at]);
            $this->stats['submissions']++;

            foreach ($filesByParent->get($r->id, []) as $f) {
                $submission->files()->create([
                    'path' => $f->file_path, 'original_name' => $f->original_name ?: basename($f->file_path),
                    'size' => min((int) ($f->file_size ?? 0), 2147483647), 'created_at' => $f->created_at,
                ]);
                $this->stats['files']++;
            }
            if (! empty($r->admin_comment)) {
                $assignment->comments()->create(['kind' => 'validation', 'body' => 'Avis formateur (import) : '.$r->admin_comment, 'created_at' => $r->updated_at]);
            }
        }
    }

    private array $projects = [];

    private function phone(?string $raw): ?string
    {
        $phone = preg_replace('/[^\d+]/', '', (string) $raw);

        return $phone !== '' ? substr($phone, 0, 30) : null;
    }

    private function matricule(): string
    {
        $next = (int) (Student::max('id') ?? 0) + 1;

        return 'EVC-IMP-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
