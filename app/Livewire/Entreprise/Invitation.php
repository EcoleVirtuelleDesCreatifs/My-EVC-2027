<?php

namespace App\Livewire\Entreprise;

use App\Models\AuditLog;
use App\Models\RecoCompany;
use App\Models\User;
use App\Notifications\Avis;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Invitation d'une entreprise sélectionnée pour le RECO 60 : accepter (et créer son compte) ou refuser. */
#[Layout('layouts.entreprise')]
class Invitation extends Component
{
    #[Locked]
    public string $token;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $accord = false;

    public bool $refus = false;

    public string $motif = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $co = $this->company();
        $this->name = (string) $co->manager_name;
        $this->email = (string) $co->manager_email;
        $co->forceFill(['last_access_at' => now()])->saveQuietly();
    }

    private function company(): RecoCompany
    {
        return RecoCompany::parJeton($this->token) ?? abort(404);
    }

    private function ouverte(): RecoCompany
    {
        $co = $this->company();
        abort_if($co->user_id || $co->declined_at || $co->invitationExpiree(), 422, 'Cette invitation n\'est plus valable.');

        return $co;
    }

    public function accepter()
    {
        $this->ouverte();
        $this->email = strtolower(trim($this->email));
        $this->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:150|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()], 'accord' => 'accepted'],
            ['email.unique' => 'Cette adresse a déjà un compte MY EVC. Utilisez une autre adresse.', 'accord.accepted' => 'Cochez cette case pour accepter.'],
            ['name' => 'nom', 'email' => 'e-mail', 'password' => 'mot de passe']);

        $user = DB::transaction(function () {
            $co = RecoCompany::lockForUpdate()->findOrFail($this->ouverte()->id);
            abort_if($co->user_id, 422);
            $user = User::create(['name' => trim($this->name), 'email' => $this->email, 'phone' => mb_substr((string) $co->manager_phone, 0, 30), 'password' => $this->password]);
            $user->forceFill(['email_verified_at' => now(), 'status' => 'actif'])->save();
            $user->assignRole('entreprise');
            $co->update(['user_id' => $user->id, 'manager_name' => $user->name, 'manager_email' => $user->email, 'accepted_at' => now()]);
            $co->couperLien();   // l'invitation ne sert qu'une fois

            return $user;
        });
        $co = $user->recoCompany;
        User::permission('admin.reco')->get()->each->notify(new Avis('Invitation acceptée', $co->name.' rejoint le RECO 60. Vous pouvez lui attribuer un étudiant.', route('admin.reco.entreprises'), 'fa-building-circle-check', 'ok'));
        AuditLog::record('RECO 60 : invitation acceptée', $co->name);
        Auth::login($user);
        session()->regenerate();
        session()->flash('toast', 'Bienvenue ! Complétez votre fiche pour aider votre futur étudiant.');

        return $this->redirectRoute('entreprise.fiche');
    }

    public function refuser(): void
    {
        $co = $this->ouverte();
        $this->validate(['motif' => 'nullable|string|max:250']);
        $co->update(['declined_at' => now(), 'declined_reason' => trim($this->motif) ?: null]);
        User::permission('admin.reco')->get()->each->notify(new Avis('Invitation refusée', $co->name.' ne participe pas au RECO 60.'.($co->declined_reason ? ' Motif : '.$co->declined_reason : ''), route('admin.reco.entreprises'), 'fa-building-circle-xmark', 'warn'));
        AuditLog::record('RECO 60 : invitation refusée', $co->name);
    }

    public function render()
    {
        return view('livewire.entreprise.invitation', ['co' => $this->company()])->layoutData(['title' => 'Invitation RECO 60']);
    }
}
