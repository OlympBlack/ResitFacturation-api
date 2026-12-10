<?php

namespace Database\Seeders;

use App\Models\DgiConfiguration;
use Illuminate\Database\Seeder;

class DgiConfigurationSeeder extends Seeder
{
    /**
     * Compte e-MCF de test déjà existant (réutilisé depuis GESCANO).
     *
     * Le jeton JWT n'est volontairement pas versionné : tant qu'il n'est pas
     * renseigné, la configuration reste en mode simulateur (repli hors-ligne).
     */
    public function run(): void
    {
        DgiConfiguration::updateOrCreate(
            ['id' => 1],
            [
                'libelle' => 'DGI Bénin (test)',
                'environnement' => 'test',
                'url_facturation' => 'https://developper.impots.bj/sygmef-emcf/api/invoice',
                'url_information' => 'https://developper.impots.bj/sygmef-emcf/api/info',
                'ifu' => '3202477619034',
                'nim' => 'TS01019956',
                'token_chiffre' => null,
                'shop_name' => 'Cabinet GESCANO',
                'shop_address' => 'Cotonou, Caboma',
                'simulateur' => true,
                'actif' => true,
            ],
        );
    }
}
