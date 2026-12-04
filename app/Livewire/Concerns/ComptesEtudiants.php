<?php

namespace App\Livewire\Concerns;

use App\Models\AuditLog;
use App\Models\Student;
use App\Notifications\CompteActive;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;

/** Actions de cycle de vie d'un compte étudiant : suspension/réactivation et suppression définitive. */
trait ComptesEtudiants
{
    /** Renvoie le lien d'activation (nouveau jeton valable 7 jours) à un compte pas encore activé. */
    public function relancer(int $id): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $s = Student::with('user')->findOrFail($id);
        if (! $s->user->email || $s->user->email_verified_at) {
            $this->toast('Le compte de '.$s->user->name.' est déjà activé.', 'info');

            return;
        }
        $s->user->notify(new CompteActive(Password::broker('activations')->createToken($s->user), $s->matricule));
        AuditLog::record('Lien d\'activation renvoyé', $s->matricule.' — '.$s->user->email);
        $this->toast('Lien d\'activation renvoyé à '.$s->user->email.'.', 'ok');
    }

    /** Suspend ou réactive le compte : un étudiant suspendu ne peut plus se connecter. */
    public function basculerSuspension(int $id): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $s = Student::with('user')->findOrFail($id);
        $new = $s->status === 'suspendu' ? 'actif' : 'suspendu';
        $s->update(['status' => $new]);
        $s->user->update(['status' => $new]);
        AuditLog::record($new === 'suspendu' ? 'Compte étudiant désactivé' : 'Compte étudiant réactivé', $s->matricule.' — '.$s->user->name);
        $this->toast($new === 'suspendu' ? 'Compte désactivé : '.$s->user->name.' ne peut plus se connecter.' : 'Compte réactivé : '.$s->user->name.' peut à nouveau se connecter.', $new === 'suspendu' ? 'warn' : 'ok');
    }

    /** Suppression définitive : utilisateur + étudiant + échéancier, versements, présences, projets et certificats (cascades). */
    public function supprimer(int $id): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $s = Student::with('user')->findOrFail($id);
        $trace = $s->matricule.' — '.$s->user->name;
        if ($s->user->avatar_path) {
            Storage::disk('public')->delete($s->user->avatar_path);
        }
        $s->user->delete();
        AuditLog::record('Compte étudiant supprimé définitivement', $trace);
        $this->toast('Supprimé définitivement : '.$trace.'.', 'warn');
    }
}
