<?php

namespace App\Services\Dgi;

use App\Models\DgiConfiguration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Client HTTP réel de l'API e-MCF (JSON + JWT Bearer).
 * Les URLs et le jeton proviennent de la table dgi_configurations.
 */
class DgiHttpClient implements DgiClientInterface
{
    public function __construct(protected DgiConfiguration $config)
    {
        if ($this->config->estSimulateur()) {
            throw new RuntimeException(
                'Configuration DGI en mode simulateur : le client HTTP réel ne peut pas être instancié.'
            );
        }
    }

    public function statut(): array
    {
        return $this->request('GET', $this->config->url_facturation.'/');
    }

    public function soumettreFacture(array $invoiceData): array
    {
        return $this->request('POST', $this->config->url_facturation.'/', $invoiceData);
    }

    public function finaliserFacture(string $uid, string $action): array
    {
        // Documentation e-MCF : PUT /api/invoice/{uid}/confirm et .../cancel
        if (! in_array($action, ['confirm', 'cancel'], true)) {
            throw new RuntimeException("Action de finalisation invalide : {$action}");
        }

        return $this->request('PUT', rtrim($this->config->url_facturation, '/')."/{$uid}/{$action}");
    }

    public function detailsFactureEnAttente(string $uid): array
    {
        return $this->request('GET', rtrim($this->config->url_facturation, '/')."/{$uid}");
    }

    public function taxGroups(): array
    {
        return $this->request('GET', rtrim($this->config->url_information, '/').'/taxGroups');
    }

    public function invoiceTypes(): array
    {
        return $this->request('GET', rtrim($this->config->url_information, '/').'/invoiceTypes');
    }

    public function paymentTypes(): array
    {
        return $this->request('GET', rtrim($this->config->url_information, '/').'/paymentTypes');
    }

    private function request(string $method, string $url, ?array $body = null): array
    {
        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.$this->config->token_chiffre,
            'Accept' => 'application/json',
        ])->timeout(20);

        $response = match ($method) {
            // Toute requête POST/PUT doit contenir un corps JSON (sinon HTTP 400 côté DGI)
            'POST' => $response->asJson()->post($url, $body ?? []),
            'PUT' => $response->asJson()->put($url, $body ?? []),
            default => $response->get($url),
        };

        if ($response->failed()) {
            Log::warning('Appel API DGI en échec', [
                'url' => $url,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        }

        return $response->json() ?? [];
    }
}
