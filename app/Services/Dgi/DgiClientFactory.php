<?php

namespace App\Services\Dgi;

use App\Models\DgiConfiguration;
use RuntimeException;

class DgiClientFactory
{
    /**
     * Retourne le client DGI adapté à la configuration active
     * (simulateur tant que les accès réels ne sont pas fournis).
     */
    public function make(?DgiConfiguration $config = null): DgiClientInterface
    {
        $config = $config ?? DgiConfiguration::active()->first();

        if (! $config) {
            throw new RuntimeException(
                'Aucune configuration DGI active. Configurez-la dans les paramètres de facturation.'
            );
        }

        return $config->estSimulateur()
            ? new SimulateurDgiClient($config)
            : new DgiHttpClient($config);
    }
}
