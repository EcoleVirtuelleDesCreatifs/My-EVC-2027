<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Student;
use App\Services\OnlinePaymentService;
use App\Services\XpayeClient;

class Parametres extends Page
{
    public array $values = [];

    public string $xpCle = '';

    public string $xpSecret = '';

    public string $xpMatricule = '';

    public string $xpFrais = '';

    public function mount(): void
    {
        foreach (array_keys(Setting::DEFAULTS) as $k) {
            $this->values[$k] = (string) Setting::get($k);
        }
        $this->xpMatricule = (string) Setting::get('xpaye_matricule_test');
        $this->xpFrais = str_replace('.', ',', (string) OnlinePaymentService::taux());
    }

    public function enregistrer(): void
    {
        $this->validate(['values.school_email' => 'required|email', 'values.whatsapp_ci' => 'required|digits_between:8,15', 'values.stage_depuis' => 'nullable|date_format:Y-m-d', 'values.penalite_retard' => 'required|integer|min:0|max:100000', 'values.penalite_depuis' => 'nullable|date_format:Y-m-d', 'values.whatsapp_fr' => 'nullable|digits_between:8,15', 'values.ga4_measurement_id' => 'nullable|regex:/^G-[A-Z0-9]{6,10}$/', 'values.meta_pixel_id' => 'nullable|digits_between:15,16', 'values.*' => 'nullable|string|max:255'],
            [], ['values.whatsapp_ci' => 'WhatsApp Côte d\'Ivoire', 'values.whatsapp_fr' => 'WhatsApp France', 'values.school_email' => 'e-mail', 'values.stage_depuis' => 'date de début du stage obligatoire', 'values.penalite_retard' => 'pénalité de retard', 'values.penalite_depuis' => 'date de début des pénalités', 'values.ga4_measurement_id' => 'ID de mesure GA4', 'values.meta_pixel_id' => 'ID Meta Pixel']);
        foreach ($this->values as $k => $v) {
            Setting::put($k, $v);
        }
        AuditLog::record('Paramètres modifiés');
        $this->toast('Paramètres enregistrés.');
    }

    /** Les secrets saisis ne repartent jamais vers le navigateur : ils sont vidés dans tous les cas. */
    public function connecterXpaye(OnlinePaymentService $svc): void
    {
        abort_unless(auth()->user()->can('admin.parametres'), 403);
        [$cle, $secret, $matricule] = [trim($this->xpCle), trim($this->xpSecret), strtoupper(trim($this->xpMatricule))];
        $this->reset('xpCle', 'xpSecret');
        $this->resetErrorBag();
        if ($cle !== '' && ! preg_match(XpayeClient::FORMAT_CLE, $cle)) {
            $this->addError('xpCle', str_contains($cle, '_pk_') ? 'C’est la clé publique. Collez la clé secrète, qui commence par xp_live_sk_ ou xp_test_sk_.' : 'La clé secrète commence par xp_live_sk_ ou xp_test_sk_.');

            return;
        }
        if ($secret !== '' && ! preg_match('/\Awhsec_[A-Za-z0-9_\-+\/=]{8,200}\z/', $secret)) {
            $this->addError('xpSecret', 'Ce secret commence par whsec_.');

            return;
        }
        if ($matricule !== '' && ! Student::where('matricule', $matricule)->exists()) {
            $this->addError('xpMatricule', 'Aucun étudiant ne porte ce matricule.');

            return;
        }
        $frais = str_replace(',', '.', trim($this->xpFrais));
        if (! preg_match('/\A\d{1,2}(\.\d{1,2})?\z/', $frais) || (float) $frais > 20) {
            $this->addError('xpFrais', 'Indiquez un pourcentage entre 0 et 20.');

            return;
        }
        Setting::put('xpaye_frais', $frais);
        Setting::put('xpaye_matricule_test', $matricule ?: null);
        if ($cle !== '') {
            try {
                $svc->connecter($cle);
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->addError('xpCle', $e->getMessage());

                return;
            }
        }
        if ($secret !== '') {
            XpayeClient::ranger('xpaye_webhook', $secret);
        }
        AuditLog::record('Paiement en ligne : réglages modifiés');
        $this->toast('Réglages XPaye enregistrés.');
    }

    public function deconnecterXpaye(): void
    {
        abort_unless(auth()->user()->can('admin.parametres'), 403);
        XpayeClient::ranger('xpaye_cle', null);
        XpayeClient::ranger('xpaye_webhook', null);
        AuditLog::record('Paiement en ligne désactivé');
        $this->toast('Paiement en ligne désactivé.', 'info');
    }

    public function render()
    {
        return $this->page('livewire.admin.parametres', ['labels' => Setting::DEFAULTS, 'xp' => ['cle' => XpayeClient::secret('xpaye_cle'), 'webhook' => (bool) XpayeClient::secret('xpaye_webhook'), 'marchand' => Setting::get('xpaye_marchand')]], 'Paramètres', 'Administration <span class="sep">›</span> Système');
    }
}
