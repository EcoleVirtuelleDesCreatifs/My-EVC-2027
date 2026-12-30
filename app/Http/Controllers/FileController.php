<?php

namespace App\Http\Controllers;

use App\Models\CandidatureFile;
use App\Models\Message;
use App\Models\RecoEntry;
use App\Models\RecoProject;
use App\Models\Video;
use App\Models\Resource;
use App\Models\SubmissionFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Téléchargements protégés : bibliothèque, dépôts de projets, pièces des candidatures. */
class FileController extends Controller
{
    public function resource(Request $request, Resource $resource)
    {
        $student = $request->user()->student;
        abort_unless($student, 403);
        $achete = $student->aAchete($resource->id);   // un livre acheté reste accessible, même retiré de la bibliothèque
        abort_unless($achete || $resource->published, 403);
        $formationIds = $student->formations->pluck('id')->all();
        abort_unless($achete || ! $resource->formation_id
            || in_array($resource->formation_id, $formationIds)
            || $resource->formations->whereIn('id', $formationIds)->isNotEmpty(), 403);

        if ($resource->isPaid() && ! $achete) {
            return redirect()->route('etudiant.bibliotheque', ['livre' => $resource->id]);
        }

        if ($student->downloads()->firstOrCreate(['resource_id' => $resource->id])->wasRecentlyCreated) {
            Resource::whereKey($resource->id)->toBase()->increment('downloads_count');   // sans toucher à la date de mise à jour, lue par Google
        }
        if ($resource->isExternal()) {
            return redirect()->away($resource->url);
        }
        abort_unless($resource->path && Storage::disk('local')->exists($resource->path), 404, 'Fichier indisponible pour le moment.');

        return Storage::disk('local')->download($resource->path, Str::slug($resource->title).'.'.pathinfo($resource->path, PATHINFO_EXTENSION));
    }

    /** Preuve de paiement d'un livre : équipe des finances seulement. */
    public function achat(Request $request, \App\Models\ResourcePurchase $achat)
    {
        abort_unless($request->user()->can('admin.finances'), 403);
        abort_unless($achat->proof_path && Storage::disk('local')->exists($achat->proof_path), 404, 'Aucune preuve jointe.');

        return Storage::disk('local')->response($achat->proof_path, $achat->reference().'.'.pathinfo($achat->proof_path, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff']);
    }

    /** CV ou lettre de motivation d'un étudiant : lui-même ou un membre de l'équipe. */
    public function dossier(Request $request, \App\Models\Student $student, string $kind)
    {
        abort_unless(in_array($kind, ['cv', 'lm'], true), 404);
        $u = $request->user();
        abort_unless($u->student?->id === $student->id || in_array($u->space(), ['admin', 'formateur'], true), 403);
        [$path, $name] = $kind === 'cv' ? [$student->cv_path, $student->cv_name] : [$student->lm_path, $student->lm_name];
        abort_unless($path && Storage::disk('local')->exists($path), 404, 'Aucun fichier déposé.');

        return Storage::disk('local')->download($path, $name ?: basename($path));
    }

    /** CV joint à une candidature d'offre d'emploi : étudiant propriétaire ou équipe. */
    public function offre(Request $request, \App\Models\JobApplication $application)
    {
        $u = $request->user();
        abort_unless($u->student?->id === $application->student_id || in_array($u->space(), ['admin', 'formateur'], true), 403);
        abort_unless($application->cv_path && Storage::disk('local')->exists($application->cv_path), 404, 'Aucun fichier joint.');

        return Storage::disk('local')->download($application->cv_path, $application->cv_name ?: basename($application->cv_path));
    }

    /** Photo d'identité jointe à une candidature, affichée en ligne (administratif). */
    public function candidaturePhoto(Request $request, \App\Models\Candidature $candidature)
    {
        $u = $request->user();
        abort_unless($u->student?->id === $candidature->student_id || $u->can('admin.candidatures') || in_array($u->space(), ['admin'], true), 403);
        $file = $candidature->files()->oldest()->get()
            ->first(fn ($f) => preg_match('/\.(jpe?g|png|webp|gif)$/i', $f->original_name ?? '') && Storage::disk('local')->exists($f->path));
        abort_unless($file, 404, 'Aucune photo disponible.');

        return response()->file(Storage::disk('local')->path($file->path));
    }

    /** Photo de profil de l'étudiant : photo d'identité jointe à sa candidature. */
    public function photo(Request $request, \App\Models\Student $student)
    {
        $u = $request->user();
        abort_unless($u->student?->id === $student->id || in_array($u->space(), ['admin', 'formateur'], true), 403);
        $file = $student->photoCandidature();
        abort_unless($file, 404, 'Aucune photo disponible.');

        return response()->file(Storage::disk('local')->path($file->path));
    }

    /** Fichier joint aux consignes : équipe habilitée, formateurs de la formation et étudiants ayant reçu le projet. */
    public function projectFile(Request $request, \App\Models\ProjectFile $file)
    {
        $this->authorizeProjectFile($request, $file);

        return Storage::disk('local')->download($file->path, $file->original_name);
    }

    /** Image placée dans le texte des consignes, affichée dans la page. */
    public function projectImage(Request $request, \App\Models\ProjectFile $file)
    {
        $this->authorizeProjectFile($request, $file);
        $mime = Storage::disk('local')->mimeType($file->path);
        abort_unless($file->inline && in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true), 404);

        return response()->file(Storage::disk('local')->path($file->path), ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function authorizeProjectFile(Request $request, \App\Models\ProjectFile $file): void
    {
        $u = $request->user();
        $student = $u->student;
        $allowed = $u->can('admin.projets')
            || in_array($file->project->formation_id, $u->taughtFormationIds())
            || ($student && ! $student->isReadOnly() && $student->assignments()->where('project_id', $file->project_id)->exists());
        abort_unless($allowed, 403);
        abort_unless(Storage::disk('local')->exists($file->path), 404, 'Ce fichier n’est plus disponible. Contactez l’administration.');
    }

    public function submission(Request $request, SubmissionFile $file)
    {
        $this->authorizeSubmission($request, $file);
        abort_unless(Storage::disk('local')->exists($file->path), 404, 'Ce fichier n’est plus disponible. Contactez l’administration.');

        return Storage::disk('local')->download($file->path, $file->original_name);
    }

    /** Aperçu d'une image rendue (portfolio), redimensionnée et affichée dans le navigateur. */
    public function submissionPreview(Request $request, SubmissionFile $file)
    {
        $this->authorizeSubmission($request, $file);
        $ext = strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION));
        if ($mime = \App\Support\Portfolio::INLINE[$ext] ?? null) {
            abort_unless(Storage::disk('local')->exists($file->path), 404);

            return response()->file(Storage::disk('local')->path($file->path), ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
        }
        $path = \App\Support\Portfolio::thumbnail($file, (int) $request->query('w', 960));
        abort_unless($path, 404);

        return response()->file($path, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    private function authorizeSubmission(Request $request, SubmissionFile $file): void
    {
        $a = $file->submission->assignment->load('project', 'student');
        $u = $request->user();
        $allowed = $u->id === $a->student->user_id
            || ($u->space() === 'formateur' && in_array($a->project->formation_id, $u->taughtFormationIds()))
            || $u->can('admin.projets') || $u->can('admin.etudiants');
        abort_unless($allowed, 403);
    }

    public function studio(Request $request, \App\Models\StudioGroupe $groupe)
    {
        $u = $request->user();
        abort_unless($u->can('admin.projets') || ($u->space() === 'formateur' && in_array($groupe->formation_id, $u->taughtFormationIds()))
            || ($u->student && $groupe->membres()->where('student_id', $u->student->id)->exists()), 403);
        abort_unless($groupe->path && Storage::disk('local')->exists($groupe->path), 404, 'Ce fichier n’est plus disponible.');

        return Storage::disk('local')->download($groupe->path, $groupe->original_name);
    }

    /** Projet téléchargé par un juré : lien signé, tant que l'évaluation est ouverte. */
    public function jury(\App\Models\StudioEvaluation $evaluation)
    {
        $g = $evaluation->groupe;
        abort_unless($evaluation->ouverte(), 403, 'Cette évaluation est close.');
        abort_unless($g->path && Storage::disk('local')->exists($g->path), 404, 'Ce fichier n’est plus disponible.');

        return Storage::disk('local')->download($g->path, $g->original_name);
    }

    public function finalReport(Request $request, \App\Models\FinalReport $report)
    {
        $u = $request->user();
        abort_unless($u->id === $report->student->user_id || $u->can('admin.etudiants')
            || ($u->space() === 'formateur' && in_array($report->formation_id, $u->taughtFormationIds())), 403);
        abort_unless(Storage::disk('local')->exists($report->path), 404, 'Ce fichier n’est plus disponible.');

        return Storage::disk('local')->download($report->path, $report->original_name);
    }

    public function expenseReceipt(Request $request, \App\Models\Expense $expense)
    {
        abort_unless($request->user()->can('admin.finances'), 403);
        abort_unless($expense->receipt_path && Storage::disk('local')->exists($expense->receipt_path), 404, 'Justificatif indisponible.');

        return Storage::disk('local')->download($expense->receipt_path, $expense->receipt_name ?: basename($expense->receipt_path));
    }

    /** Outil de démarrage : réservé aux étudiants de la formation (ou de toutes) et à l'équipe. */
    public function starterTool(Request $request, \App\Models\StarterTool $tool)
    {
        $u = $request->user();
        $student = $u->student;
        $allowed = $u->can('admin.bibliotheque') || $u->space() === 'formateur'
            || ($student && ! $student->isReadOnly() && $tool->published && (! $tool->formation_id || $student->formations->contains('id', $tool->formation_id)));
        abort_unless($allowed, 403);
        abort_unless($tool->path && Storage::disk('local')->exists($tool->path), 404, 'Ce fichier n’est plus disponible.');
        if ($student) {
            \Illuminate\Support\Facades\DB::table('starter_tools')->where('id', $tool->id)->increment('downloads');
        }

        return Storage::disk('local')->download($tool->path, $tool->original_name);
    }

    public function candidature(CandidatureFile $file)
    {
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->original_name);
    }

    /** Lecture d'une vidéo hébergée (avec reprise : requêtes « Range » gérées). */
    public function video(Request $request, Video $video)
    {
        $u = $request->user();
        $allowed = ($u->student && $video->published && $u->student->formations->contains('id', $video->formation_id))
            || in_array($video->formation_id, $u->taughtFormationIds()) || $u->can('admin.webtv');
        abort_unless($allowed && $video->path && Storage::disk('local')->exists($video->path), 403);

        return response()->file(Storage::disk('local')->path($video->path), ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function message(Request $request, Message $message)
    {
        abort_unless($message->conversation->participants()->where('users.id', $request->user()->id)->exists() && $message->file_path, 403);
        abort_unless(Storage::disk('local')->exists($message->file_path), 404);

        return Storage::disk('local')->download($message->file_path, $message->file_name);
    }

    public function recoEntry(Request $request, RecoEntry $entry)
    {
        $this->authorizeReco($request, $entry->project);
        abort_unless($entry->file_path && Storage::disk('local')->exists($entry->file_path), 404);

        return Storage::disk('local')->download($entry->file_path, $entry->file_name);
    }

    public function recoReport(Request $request, RecoProject $project)
    {
        $this->authorizeReco($request, $project);
        abort_unless($project->report_path && Storage::disk('local')->exists($project->report_path), 404);

        return Storage::disk('local')->download($project->report_path, $project->report_name);
    }

    public function recoTask(Request $request, \App\Models\RecoTask $task)
    {
        $this->authorizeReco($request, $task->project);
        abort_unless($task->file_path && Storage::disk('local')->exists($task->file_path), 404);

        return Storage::disk('local')->download($task->file_path, $task->file_name);
    }

    /** Document de l'entreprise : son responsable, l'étudiant attribué et l'équipe. */
    public function recoDocument(Request $request, \App\Models\RecoDocument $document)
    {
        $u = $request->user();
        $co = $document->company;
        $allowed = $co->user_id === $u->id || $u->can('admin.reco')
            || ($u->student && $co->projects()->where('student_id', $u->student->id)->whereIn('status', RecoProject::OPEN)->exists())
            || $co->projects()->whereIn('formation_id', $u->taughtFormationIds())->exists();
        abort_unless($allowed, 403);
        abort_unless(Storage::disk('local')->exists($document->file_path), 404);

        return Storage::disk('local')->download($document->file_path, $document->file_name);
    }

    private function authorizeReco(Request $request, RecoProject $p): void
    {
        $u = $request->user();
        abort_unless($u->id === $p->student->user_id || ($p->company && $p->company->user_id === $u->id) || in_array($p->formation_id, $u->taughtFormationIds()) || $u->can('admin.reco'), 403);
    }
}
