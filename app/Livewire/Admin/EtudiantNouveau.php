<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\Formation;
use App\Models\Payment;
use App\Models\Promotion;
use App\Services\InvitationService;
use Illuminate\Support\Carbon;

/** Invitation d'un étudiant : compte + inscriptions + tarif convenu + situation financière, puis e-mail d'activation. */
class EtudiantNouveau extends Page
{
    /* Identité minimale — l'étudiant complètera son dossier depuis son espace */
    public string $prenoms = '';

    public string $nom = '';

    public string $email = '';

    public string $telephone = '';

    /* Inscription */
    public ?int $sessionId = null;

    public string $mode = 'En ligne';

    /** @var array<int, bool> formation_id => cochée */
    public array $choisies = [];

    /** @var array<int, ?int> formation_id => tarif convenu (remise si < catalogue) */
    public array $prix = [];

    /** Formation personnalisée (hors catalogue) — l'admin fixe nom et prix */
    public bool $customOn = false;

    public string $customNom = '';

    public ?int $customPrix = null;

    /* Déjà réglé sur l'ancienne plateforme : 'aucun' | 'versement' | 'reduction' */
    public string $ajustement = 'aucun';

    public ?int $ajustMontant = null;

    public string $ajustMethode = 'Virement bancaire';

    public ?string $ajustDate = null;

    public ?string $ajustNote = null;

    public bool $envoyer = true;

    public function updatedChoisies($value, ?string $key = null): void
    {
        preg_match('/(\d+)$/', (string) $key, $m);
        $id = (int) ($m[1] ?? 0);
        if ($id && ! isset($this->prix[$id])) {
            $this->prix[$id] = Formation::find($id)?->price;
        }
    }

    public function inviter(InvitationService $svc): void
    {
        $finances = auth()->user()->can('admin.finances');
        $this->choisies = array_filter($this->choisies); // cases réellement cochées
        $this->validate([
            'prenoms' => 'required|string|max:120', 'nom' => 'required|string|max:80',
            'email' => 'required|email|max:150|unique:users,email', 'telephone' => 'nullable|string|max:30',
            'sessionId' => 'required|exists:promotions,id', 'mode' => 'required|in:En ligne,Présentiel',
            'choisies' => 'nullable|array', 'choisies.*' => 'boolean',
            'prix.*' => $finances ? 'nullable|integer|min:0' : 'prohibited',
            'customOn' => $finances ? 'boolean' : 'prohibited',
            'customNom' => $this->customOn && $finances ? 'required|string|min:2|max:80' : 'nullable',
            'customPrix' => $this->customOn && $finances ? 'required|integer|min:500' : 'nullable',
            'ajustement' => $finances ? 'required|in:aucun,versement,reduction' : 'required|in:aucun',
            'ajustMontant' => 'required_if:ajustement,versement,reduction|nullable|integer|min:500',
            'ajustMethode' => 'required_if:ajustement,versement|in:'.implode(',', Payment::METHODS),
            'ajustDate' => 'required_if:ajustement,versement|nullable|date|before_or_equal:today',
            'ajustNote' => 'nullable|string|max:120',
        ], [], ['prenoms' => 'prénoms', 'nom' => 'nom', 'email' => 'e-mail', 'telephone' => 'téléphone',
            'sessionId' => 'session', 'choisies' => 'formations', 'ajustMontant' => 'montant déjà réglé',
            'ajustMethode' => 'moyen de paiement', 'ajustDate' => 'date du versement',
            'customNom' => 'nom de la formation personnalisée', 'customPrix' => 'prix de la formation personnalisée']);

        if (collect($this->choisies)->filter()->isEmpty() && ! $this->customOn) {
            throw \Illuminate\Validation\ValidationException::withMessages(
                ['choisies' => 'Cochez au moins une formation ou saisissez une formation personnalisée.']);
        }

        $formations = collect($this->choisies)->filter()->keys()
            ->map(fn ($id) => ['id' => (int) $id, 'prix' => $finances && isset($this->prix[$id]) ? (int) $this->prix[$id] : Formation::findOrFail($id)->price])->all();
        if ($finances && $this->customOn) {
            $formations[] = ['custom' => trim($this->customNom), 'prix' => (int) $this->customPrix];
        }

        try {
            $student = $svc->invite([
                'first_name' => $this->prenoms, 'last_name' => $this->nom, 'email' => $this->email, 'phone' => $this->telephone ?: null,
                'promotion_id' => $this->sessionId, 'mode' => $this->mode, 'formations' => $formations,
                'ajustement' => $this->ajustement === 'aucun' ? null : [
                    'type' => $this->ajustement, 'montant' => (int) $this->ajustMontant,
                    'methode' => $this->ajustMethode, 'date' => $this->ajustDate ?: now()->toDateString(), 'note' => $this->ajustNote,
                ],
                'envoyer' => $this->envoyer,
            ], auth()->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            $this->toast('Création impossible : '.$e->getMessage(), 'warn');

            return;
        }

        $this->toast($this->envoyer
            ? 'Invitation envoyée à '.$this->email.' — '.$student->matricule.'.'
            : 'Compte créé sans invitation — '.$student->matricule.'.');
        $this->redirectRoute('admin.etudiant', $student);
    }

    public function render()
    {
        $formations = Formation::active()->orderBy('position')->get();
        foreach ($formations->whereIn('id', array_keys(array_filter($this->choisies))) as $f) {
            $this->prix[$f->id] ??= $f->price;
        }
        $total = collect($this->choisies)->filter()->keys()->sum(fn ($id) => (int) ($this->prix[$id] ?? $formations->find($id)?->price ?? 0))
            + ($this->customOn ? (int) $this->customPrix : 0);

        return $this->page('livewire.admin.etudiant-nouveau', [
            'formations' => $formations,
            'promotions' => Promotion::orderByDesc('starts_on')->get(),
            'finances' => auth()->user()->can('admin.finances'),
            'total' => $total,
        ], 'Inviter un étudiant', 'Administration <span class="sep">›</span> <a href="'.route('admin.etudiants').'" wire:navigate>Étudiants</a> <span class="sep">›</span> Inviter');
    }
}
