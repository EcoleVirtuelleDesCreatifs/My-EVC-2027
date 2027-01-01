<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Student;
use App\Models\Trainer;
use App\Models\User;
use App\Notifications\Avis;
use App\Support\Departements;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class MessagingService
{
    /**
     * Destinataires possibles :
     *   étudiant  → ses formateurs et l'équipe de l'école (relation étudiants, finances, pédagogie…) ;
     *   formateur → ses étudiants, les autres formateurs et l'équipe ;
     *   équipe    → tout le monde.
     */
    public function recipients(User $u): Collection
    {
        $staff = User::where('status', 'actif')->whereHas('roles', fn ($q) => $q->whereNotIn('name', ['etudiant', 'formateur', 'entreprise']))->get();
        $list = match ($u->space()) {
            'etudiant' => User::whereIn('id', Trainer::whereIn('formation_id', $u->student->formations->pluck('id'))->pluck('user_id'))->get()->merge($staff),
            'formateur' => User::whereIn('id', Student::whereHas('enrollments', fn ($q) => $q->whereIn('formation_id', $u->taughtFormationIds())->where('enrollments.status', 'en_cours'))->actifs()->pluck('user_id'))->get()
                ->merge(User::role('formateur')->get())->merge($staff),
            default => User::where('status', 'actif')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'entreprise'))->get(),
        };

        return $list->unique('id')->reject(fn ($x) => $x->id === $u->id)->sortBy('name')->values();
    }

    public function start(User $from, array $toIds, string $subject, string $body, ?UploadedFile $file = null): Conversation
    {
        $allowed = $this->recipients($from)->pluck('id');
        $to = collect($toIds)->map(fn ($id) => (int) $id)->filter(fn ($id) => $allowed->contains($id))->unique();
        abort_if($to->isEmpty(), 422, 'Destinataire non autorisé.');

        $c = DB::transaction(function () use ($from, $to, $subject) {
            $c = Conversation::create(['subject' => $subject, 'created_by' => $from->id]);
            $c->participants()->attach($to->push($from->id)->unique()->all());

            return $c;
        });
        $this->send($c, $from, $body, $file);

        return $c;
    }

    /** Écrire à un département : une seule conversation par étudiant et par département, lue par tous ses membres. */
    public function departement(User $etudiant, string $cle, string $body, ?UploadedFile $file = null): Conversation
    {
        $d = $etudiant->space() === 'etudiant' ? Departements::pour($etudiant)->get($cle) : null;
        abort_unless($d, 404);
        $c = Conversation::firstOrCreate(['created_by' => $etudiant->id, 'departement' => $cle], ['subject' => $d->nom]);
        $c->participants()->syncWithoutDetaching([$etudiant->id]);
        $this->send($c, $etudiant, $body, $file);

        return $c;
    }

    /** Un responsable nommé après coup rejoint la conversation au message suivant de l'étudiant. */
    private function completerDepartement(Conversation $c, User $from): array
    {
        $d = $c->departement && $c->created_by === $from->id ? Departements::pour($from)->get($c->departement) : null;

        return $d ? $c->participants()->syncWithoutDetaching($d->membres->pluck('id')->all())['attached'] : [];
    }

    public function send(Conversation $c, User $from, string $body, ?UploadedFile $file = null): Message
    {
        abort_unless($c->participants()->where('users.id', $from->id)->exists(), 403);
        $arrives = $this->completerDepartement($c, $from);
        $m = $c->messages()->create(['user_id' => $from->id, 'body' => $body,
            'file_path' => $file?->store('messagerie/'.$c->id, 'local'), 'file_name' => $file?->getClientOriginalName()]);
        $previous = $c->messages()->where('id', '<', $m->id)->max('id');
        $c->update(['last_message_at' => $m->created_at]);
        $c->participants()->updateExistingPivot($from->id, ['last_read_id' => $m->id, 'last_read_at' => $m->created_at]);

        /* Une notification seulement quand la conversation passe de « lue » à « non lue » (pas une par message) */
        foreach ($c->participants()->where('users.id', '!=', $from->id)->get() as $p) {
            $read = $p->pivot->last_read_id;
            if (! $previous || in_array($p->id, $arrives) || ($read && $read >= $previous)) {
                $p->notify(new Avis('Nouveau message', $from->name.' : « '.str($body)->limit(80).' »', route('myevc.messagerie', ['c' => $c->id]), 'fa-message', 'lav'));
            }
        }

        if ($c->departement && $c->created_by === $from->id) {
            $this->avertirEquipe($c, $from, $m);
        }

        return $m;
    }

    /**
     * Quel que soit le département choisi, ses responsables et les administrateurs reçoivent un e-mail. Plusieurs messages à la suite
     * comptent pour une seule demande : nouvel e-mail après une réponse de l'école ou une demi-heure de silence.
     */
    private function avertirEquipe(Conversation $c, User $etudiant, Message $m): void
    {
        $avant = $c->messages()->where('id', '<', $m->id)->reorder()->latest('id')->first();
        if ($avant && $avant->user_id === $etudiant->id && $avant->created_at->gt(now()->subMinutes(30))) {
            return;
        }
        $participants = $c->participants()->where('users.id', '!=', $etudiant->id)->pluck('name', 'users.id');
        // Une seule fois chacun, même administrateur et responsable à la fois
        $equipe = User::where('status', 'actif')->where(fn ($w) => $w->whereIn('id', $participants->keys())->orWhereHas('roles', fn ($q) => $q->where('name', 'Super Administrateur')))->get();
        $s = $etudiant->student;
        foreach ($equipe as $membre) {
            $dedans = $participants->has($membre->id);
            $avis = new Avis('Message de '.$etudiant->name.' au département '.$c->subject,
                $etudiant->name.' vient d’écrire au département '.$c->subject.' depuis sa messagerie MY EVC.',
                $dedans ? route('myevc.messagerie', ['c' => $c->id]) : route('admin.etudiant', $s), 'fa-message', 'lav', true, [
                    'nom' => $membre->name, 'categorie' => 'MESSAGERIE ÉTUDIANTE',
                    'libelleMiseEnAvant' => 'Son message', 'miseEnAvant' => (string) str($m->body)->limit(600),
                    'details' => array_filter([
                        'Étudiant' => $etudiant->name, 'Matricule' => $s->matricule, 'Formation' => $s->formations->pluck('short_name')->implode(', '),
                        'Département' => $c->subject, 'Reçu par' => $participants->implode(', '), 'Pièce jointe' => $m->file_name,
                        'Envoyé le' => $m->created_at->format('d/m/Y à H\hi'),
                    ]),
                    'actionLabel' => $dedans ? 'Lire et répondre' : 'Ouvrir la fiche de l’étudiant',
                ]);
            // Après la réponse à l'étudiant : un serveur d'e-mail lent ne retarde jamais l'envoi de son message
            defer(fn () => rescue(fn () => Notification::route('mail', [$membre->email => $membre->name])->notify($avis)));
        }
    }

    public function markRead(Conversation $c, User $u): void
    {
        $last = $c->messages()->max('id');
        $read = $c->participants()->where('users.id', $u->id)->first()?->pivot->last_read_id;
        if ($last && $read !== $last) {
            $c->participants()->updateExistingPivot($u->id, ['last_read_id' => $last, 'last_read_at' => now()]);
        }
        $u->unreadNotifications()->where('type', Avis::class)
            ->where('data->url', route('myevc.messagerie', ['c' => $c->id]))->update(['read_at' => now()]);
    }
}
