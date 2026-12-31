<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Candidature;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\NewsletterSubscriber;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Efface un étudiant et tout ce qui lui appartient : compte, projets et fichiers rendus, versements, présences, messages, préinscription…
 * Le registre officiel des certificats, à part, n'est pas touché. Seuls un matricule et un nom restent dans le journal d'audit.
 */
class SuppressionEtudiant
{
    /** Ce qui va disparaître, pour prévenir avant de confirmer. @return array<string, int|string> */
    public function bilan(Student $s): array
    {
        $n = fn (string $t) => DB::table($t)->where('student_id', $s->id)->count();
        $verse = (int) DB::table('payments')->where('student_id', $s->id)->sum('amount');

        return array_filter(['Projets attribués ou rendus' => $n('assignments'), 'Fichiers déposés' => $this->fichiers($s)->count(), 'Versements' => ($v = $n('payments')) ? $v.' ('.fcfa($verse).')' : 0, 'Achats de livres' => $n('resource_purchases'),
            'Présences' => $n('presences'), 'Quiz passés' => $n('quiz_attempts'), 'Parcours RECO 60' => $n('reco_projects'), 'E-conventions' => $n('conventions'), 'Rapports de formation' => $n('final_reports'), 'Certificats dans MY EVC' => $n('certificates'),
            'Messages écrits' => Message::where('user_id', $s->user_id)->count(), 'Préinscriptions' => $this->candidatures($s)->count()]);
    }

    public function supprimer(Student $s): string
    {
        $s->loadMissing('user');
        $trace = $s->matricule.' — '.$s->user->name;
        $fichiers = $this->fichiers($s);
        $avatar = $s->user->avatar_path;
        DB::transaction(function () use ($s) {
            $u = $s->user;
            $mail = mb_strtolower((string) $u->email);
            $groupes = DB::table('studio_membres')->where('student_id', $s->id)->pluck('studio_groupe_id');
            $this->candidatures($s)->get()->each->delete();   // avant les versements : la préinscription y fait référence
            $discussions = DB::table('conversation_user')->where('user_id', $u->id)->pluck('conversation_id');
            Message::where('user_id', $u->id)->delete();
            $u->notifications()->delete();
            $u->syncRoles([]);
            DB::table('sessions')->where('user_id', $u->id)->delete();
            $u->delete();   // l'étudiant et ses données suivent (cascades)
            Conversation::whereIn('id', $discussions)->has('participants', '<', 2)->get()->each->delete();
            DB::table('studio_groupes')->whereIn('id', $groupes)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('studio_membres')->whereColumn('studio_membres.studio_groupe_id', 'studio_groupes.id'))->delete();
            if ($mail !== '') {
                Contact::where('email', $mail)->delete();
                NewsletterSubscriber::where('email', $mail)->whereNull('unsubscribed_at')->delete();   // un désabonnement reste noté
            }
        });
        // Les fichiers en dernier : si la base refuse, rien n'est perdu.
        Storage::disk('local')->delete($fichiers->all());
        if ($avatar) {
            Storage::disk('public')->delete($avatar);
        }
        Cache::forget(\App\Support\StatsGlobales::CACHE);
        AuditLog::record('Compte étudiant supprimé définitivement', $trace);

        return $trace;
    }

    private function candidatures(Student $s)
    {
        return Candidature::where(fn ($q) => $q->where('student_id', $s->id)->when($s->user?->email, fn ($w, $m) => $w->orWhere('email', mb_strtolower($m))));
    }

    /** Fichiers privés de l'étudiant. Un fichier de travail de groupe reste tant que le groupe a d'autres membres. */
    private function fichiers(Student $s): Collection
    {
        $reco = DB::table('reco_projects')->where('student_id', $s->id)->pluck('id');
        $seul = DB::table('studio_membres')->where('student_id', $s->id)->pluck('studio_groupe_id')->filter(fn ($g) => DB::table('studio_membres')->where('studio_groupe_id', $g)->count() === 1);

        return collect([$s->cv_path, $s->lm_path])
            ->concat(DB::table('submission_files')->join('submissions', 'submissions.id', '=', 'submission_files.submission_id')->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')->where('assignments.student_id', $s->id)->pluck('submission_files.path'))
            ->concat(DB::table('candidature_files')->whereIn('candidature_id', $this->candidatures($s)->pluck('id'))->pluck('path'))
            ->concat(DB::table('final_reports')->where('student_id', $s->id)->pluck('path'))
            ->concat(DB::table('convention_files')->join('conventions', 'conventions.id', '=', 'convention_files.convention_id')->where('conventions.student_id', $s->id)->pluck('convention_files.path'))
            ->concat(DB::table('job_applications')->where('student_id', $s->id)->pluck('cv_path'))
            ->concat(DB::table('resource_purchases')->where('student_id', $s->id)->pluck('proof_path'))
            ->concat(DB::table('messages')->where('user_id', $s->user_id)->pluck('file_path'))
            ->concat(DB::table('reco_projects')->whereIn('id', $reco)->pluck('report_path'))->concat(DB::table('reco_entries')->whereIn('reco_project_id', $reco)->pluck('file_path'))->concat(DB::table('reco_tasks')->whereIn('reco_project_id', $reco)->pluck('file_path'))
            ->concat(DB::table('studio_groupes')->whereIn('id', $seul)->pluck('path'))
            ->filter()->unique()->values();
    }
}
