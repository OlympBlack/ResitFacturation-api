<?php

namespace App\Services\Dgi;

use App\Models\DgiConfiguration;
use Illuminate\Support\Str;

/**
 * Client simulé de l'API e-MCF (repli hors-ligne).
 *
 * Il rejoue fidèlement les contraintes documentées : max 10 factures en
 * attente, expiration 2 minutes, éléments de sécurité vides en cas
 * d'annulation. Il est utilisé lorsque la configuration est marquée
 * « simulateur » ou lorsqu'aucun jeton réel n'est disponible.
 */
class SimulateurDgiClient implements DgiClientInterface
{
    /** @var array<string, array> factures en attente : uid => [date, data] */
    protected array $pending = [];

    protected const MAX_PENDING = 10;

    protected const EXPIRATION_SECONDS = 120;

    public function __construct(protected DgiConfiguration $config) {}

    public function statut(): array
    {
        $this->expirerLesDemandesObsoletees();

        return [
            'status' => true,
            'version' => '1.0-simulateur',
            'ifu' => $this->config->ifu,
            'nim' => $this->config->nim ?? 'SIM000001',
            'tokenValid' => now()->addYear()->toIso8601String(),
            'serverDateTime' => now()->toIso8601String(),
            'pendingRequestsCount' => count($this->pending),
            'pendingRequestsList' => collect($this->pending)
                ->map(fn ($p, $uid) => ['date' => $p['date']->toIso8601String(), 'uid' => $uid])
                ->values()
                ->all(),
        ];
    }

    public function soumettreFacture(array $invoiceData): array
    {
        $this->expirerLesDemandesObsoletees();

        if (empty($invoiceData['items'])) {
            return $this->erreur('3', 'La facture doit contenir les articles');
        }
        if (! isset($invoiceData['type']) || ! in_array($invoiceData['type'], ['FV', 'EV', 'FA', 'EA'], true)) {
            return $this->erreur('2', 'Type de facture n\'est pas valide');
        }
        if (empty($invoiceData['operator']['id']) || empty($invoiceData['operator']['name'])) {
            return $this->erreur('13', 'Les informations de l\'opérateur sont manquantes');
        }
        if (count($this->pending) >= self::MAX_PENDING) {
            return $this->erreur('1', 'Le nombre maximum de factures en attente est dépassé');
        }

        $uid = (string) Str::uuid();
        $this->pending[$uid] = ['date' => now(), 'data' => $invoiceData];

        return $this->calculerTotaux($invoiceData) + ['uid' => $uid];
    }

    public function finaliserFacture(string $uid, string $action): array
    {
        $this->expirerLesDemandesObsoletees();

        if (! isset($this->pending[$uid])) {
            return $this->erreur('20', 'La facture n\'existe pas ou elle est déjà finalisée / annulée');
        }

        $data = $this->pending[$uid]['data'];
        unset($this->pending[$uid]);

        if (in_array($action, ['cancel', 'annuler'], true)) {
            return [
                'dateTime' => now()->format('d/m/Y H:i:s'),
                'qrCode' => '',
                'codeMECeFDGI' => '',
                'counters' => '',
                'nim' => $this->config->nim ?? 'SIM000001',
                'refundWithAibPayment' => false,
            ];
        }

        $compteur = random_int(1, 999).'/'.random_int(1000, 9999).' '.($data['type'] ?? 'FV');
        $code = strtoupper(Str::random(4).'-'.Str::random(4).'-'.Str::random(4).'-'
            .Str::random(4).'-'.Str::random(4).'-'.Str::random(4));
        $nim = $this->config->nim ?? 'SIM000001';
        $qr = implode(';', [
            'F', $nim, $code,
            $data['ifu'] ?? ($this->config->ifu ?? ''),
            now()->format('YmdHis'),
        ]);

        return [
            'dateTime' => now()->format('d/m/Y H:i:s'),
            'qrCode' => $qr,
            'codeMECeFDGI' => $code,
            'counters' => $compteur,
            'nim' => $nim,
        ];
    }

    public function detailsFactureEnAttente(string $uid): array
    {
        $this->expirerLesDemandesObsoletees();

        if (! isset($this->pending[$uid])) {
            return $this->erreur('20', 'La facture n\'existe pas ou elle est déjà finalisée / annulée');
        }

        return $this->pending[$uid]['data'];
    }

    public function taxGroups(): array
    {
        return ['a' => 0, 'b' => 18, 'c' => 0, 'd' => 18, 'e' => 0, 'f' => 0, 'aibA' => 1, 'aibB' => 5];
    }

    public function invoiceTypes(): array
    {
        return [
            ['type' => 'FV', 'description' => 'Facture de vente'],
            ['type' => 'FA', 'description' => 'Facture d\'avoir'],
            ['type' => 'EV', 'description' => 'Facture de vente à l\'exportation'],
            ['type' => 'EA', 'description' => 'Facture d\'avoir à l\'exportation'],
        ];
    }

    public function paymentTypes(): array
    {
        return array_map(
            fn (string $type) => ['type' => $type, 'description' => $type],
            ['ESPECES', 'CHEQUES', 'MOBILEMONEY', 'CARTEBANCAIRE', 'VIREMENT', 'CREDIT', 'AUTRE']
        );
    }

    private function expirerLesDemandesObsoletees(): void
    {
        $this->pending = array_filter(
            $this->pending,
            fn ($p) => $p['date']->diffInSeconds(now()) < self::EXPIRATION_SECONDS
        );
    }

    /**
     * Recalcule les totaux comme le ferait l'e-MCF (price = PU TTC).
     */
    private function calculerTotaux(array $data): array
    {
        $taux = ['A' => 0, 'B' => 18, 'C' => 0, 'D' => 18, 'E' => 0, 'F' => 0];
        $ttcParGroupe = array_fill_keys(array_keys($taux), 0);
        $total = 0;

        foreach ($data['items'] ?? [] as $item) {
            $prix = (float) ($item['price'] ?? 0);
            $qte = (float) ($item['quantity'] ?? 1);
            $groupe = strtoupper($item['taxGroup'] ?? 'F');
            if (! isset($taux[$groupe])) {
                $groupe = 'F';
            }

            $ttc = (int) round($prix * $qte);
            $ttcParGroupe[$groupe] += $ttc;
            $total += $ttc;
        }

        $hab = (int) round($ttcParGroupe['B'] / (1 + $taux['B'] / 100));
        $had = (int) round($ttcParGroupe['D'] / (1 + $taux['D'] / 100));

        return [
            'ta' => $taux['A'], 'tb' => $taux['B'], 'tc' => $taux['C'],
            'td' => $taux['D'], 'te' => $taux['E'], 'tf' => $taux['F'],
            'taa' => $ttcParGroupe['A'], 'tab' => $ttcParGroupe['B'], 'tac' => $ttcParGroupe['C'],
            'tad' => $ttcParGroupe['D'], 'tae' => $ttcParGroupe['E'], 'taf' => $ttcParGroupe['F'],
            'hab' => $hab, 'had' => $had,
            'vab' => $ttcParGroupe['B'] - $hab,
            'vad' => $ttcParGroupe['D'] - $had,
            'aib' => 0, 'ts' => 0,
            'total' => $total,
        ];
    }

    private function erreur(string $code, string $description): array
    {
        return ['errorCode' => $code, 'errorDesc' => $description];
    }
}
