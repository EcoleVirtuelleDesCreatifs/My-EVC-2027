<?php

namespace App\Models;

use App\Notifications\ActualiteNewsletter;
use App\Notifications\MessageCampagne;
use App\Support\Publics;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Notification;

/** Envoi groupé par e-mail : une actualité ou un message de relance, expédié petit à petit par « evc:campagnes ». */
class Campagne extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['canal' => 'email'];

    protected $casts = ['publics' => 'array', 'stopped_at' => 'datetime'];

    public function envois(): HasMany
    {
        return $this->hasMany(CampagneEnvoi::class);
    }

    public function news()
    {
        return $this->belongsTo(News::class);
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Inscrit les destinataires ; rien ne part encore. @param iterable<array{email: string, name: ?string, phone?: ?string}> $personnes */
    public function destinataires(iterable $personnes): int
    {
        $lignes = collect($personnes)->unique('email')->map(fn ($p) => ['campagne_id' => $this->id, 'email' => $p['email'], 'name' => $p['name'] ?? null, 'phone' => $p['phone'] ?? null, 'etat' => 'attente', 'created_at' => now(), 'updated_at' => now()]);
        $lignes->chunk(200)->each(fn ($l) => CampagneEnvoi::insertOrIgnore($l->values()->all()));

        return $lignes->count();
    }

    /** Envoie les prochains e-mails en attente. Un désabonné ou un nouvel étudiant ajouté entre-temps est écarté. */
    public function expedier(int $max): int
    {
        if ($this->stopped_at || $this->canal !== 'email') {   // une diffusion WhatsApp part à la main, message par message
            return 0;
        }
        $faits = 0;
        foreach ($this->envois()->where('etat', 'attente')->orderBy('id')->take($max)->get() as $e) {
            // La ligne est prise avant l'envoi : deux passages simultanés n'écrivent jamais deux fois à la même personne.
            if (! CampagneEnvoi::whereKey($e->id)->where('etat', 'attente')->update(['etat' => 'envoye', 'sent_at' => now()])) {
                continue;
            }
            if (Publics::refuse($e->email)) {
                $e->update(['etat' => 'exclu', 'sent_at' => null]);

                continue;
            }
            try {
                $abonne = new NewsletterSubscriber(['email' => $e->email, 'name' => $e->name]);
                Notification::route('mail', $e->email)->notify($this->news_id ? new ActualiteNewsletter($this->news, $abonne) : new MessageCampagne($this, $abonne));
                $faits++;
            } catch (\Throwable $x) {
                report($x);
                $e->update(['etat' => 'echec', 'sent_at' => null]);
            }
        }

        return $faits;
    }

    /** Message WhatsApp personnalisé : lien prêt à ouvrir, ou null si le numéro est inutilisable. */
    public function lienWhatsapp(CampagneEnvoi $e): ?string
    {
        return \App\Support\Whatsapp::lien($e->phone, null, $this->texte($e->name));
    }

    /** « {nom} » remplacé par le nom, écrit normalement même s'il a été saisi en majuscules. */
    public function texte(?string $nom): string
    {
        $nom = trim((string) $nom);
        $nom = $nom !== '' && $nom === mb_strtoupper($nom) ? mb_convert_case($nom, MB_CASE_TITLE) : $nom;

        return trim(preg_replace('/ +([,.!])/u', '$1', str_replace('{nom}', $nom, (string) $this->message)));
    }

    /** @return array{total: int, envoye: int, attente: int, echec: int, exclu: int} */
    public function bilan(): array
    {
        $n = $this->envois()->toBase()->selectRaw('etat, count(*) as n')->groupBy('etat')->pluck('n', 'etat');

        return ['total' => (int) $n->sum()] + array_map(fn ($k) => (int) ($n[$k] ?? 0), ['envoye' => 'envoye', 'attente' => 'attente', 'echec' => 'echec', 'exclu' => 'exclu']);
    }
}
