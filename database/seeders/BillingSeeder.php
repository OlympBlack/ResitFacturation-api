<?php

namespace Database\Seeders;

use App\Models\CaisseArticle;
use App\Models\ClientMorale;
use App\Models\ClientPhysique;
use App\Models\ExerciceFacturation;
use App\Models\GroupeFacturation;
use App\Models\TypeAib;
use App\Models\TypeFacture;
use Illuminate\Database\Seeder;

class BillingSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'STD', 'libelle' => 'Facture standard', 'code_dgi' => 'FV', 'taxable' => true],
            ['code' => 'AVOIR', 'libelle' => "Facture d'avoir", 'code_dgi' => 'FA', 'taxable' => true],
            ['code' => 'EXPORT', 'libelle' => "Vente à l'exportation", 'code_dgi' => 'EV', 'taxable' => false],
            ['code' => 'EXPORT-AV', 'libelle' => "Avoir à l'exportation", 'code_dgi' => 'EA', 'taxable' => false],
        ];
        foreach ($types as $i => $type) {
            TypeFacture::updateOrCreate(
                ['code' => $type['code']],
                $type + ['actif' => true, 'ordre' => $i, 'description' => '']
            );
        }

        $groupes = [
            [
                'code' => 'A',
                'libelle' => 'Exonéré',
                'description' => "Opération non soumise à la TVA réalisée par une entreprise assujettie à la TVA (Cf. article 229 du CGI). La TVA n'est pas facturée.",
                'is_taxable' => false,
                'taux_tva' => 0,
            ],
            [
                'code' => 'B',
                'libelle' => 'Taxable 18%',
                'description' => 'Opération soumise à la TVA réalisée par une entreprise assujettie à la TVA (Cf. articles 224 et 225 du CGI). La TVA est facturée à 18 %.',
                'is_taxable' => true,
                'taux_tva' => 18,
            ],
            [
                'code' => 'C',
                'libelle' => 'Exportation',
                'description' => "Opération de vente à l'exportation de biens et services taxables et non taxables réalisée par une entreprise assujettie à la TVA (Cf. article 230 du CGI). La TVA est facturée à 0 %.",
                'is_taxable' => false,
                'taux_tva' => 0,
            ],
            [
                'code' => 'D',
                'libelle' => "TVA régime d'exception 18%",
                'description' => "Opération taxable réalisée par une entreprise assujettie à la TVA, sur laquelle l'État prend en charge, en partie ou en totalité, la TVA facturée sous forme de crédit d'impôt (Cf. article 231 du CGI). La TVA est facturée à 18 % mais payée par crédit d'impôt.",
                'is_taxable' => true,
                'taux_tva' => 18,
            ],
            [
                'code' => 'E',
                'libelle' => 'Régime TPS',
                'description' => "Opération réalisée par une entreprise relevant du régime TPS (Taxe Professionnelle Synthétique) (Cf. article 178 du CGI). La TVA n'est pas facturée ; toutefois, si la facture est adressée à une structure de l'État, la TVA est facturée à 18 % avec retenue à la source de 100 % (groupe B).",
                'is_taxable' => false,
                'taux_tva' => 0,
            ],
            [
                'code' => 'F',
                'libelle' => 'Réservé',
                'description' => "Opération réalisée par une entreprise assujettie à la TVA, soumise à la fois à la TVA et à d'autres taxes telles que la Taxe de Séjour (articles 291 à 293) ou la Contribution sur la Vente de Services de Communications Électroniques (article 273 du CGI). TVA et autres taxes facturées selon les modes de calcul prévus.",
                'is_taxable' => false,
                'taux_tva' => 0,
            ],
        ];
        foreach ($groupes as $i => $groupe) {
            GroupeFacturation::updateOrCreate(
                ['code' => $groupe['code']],
                $groupe + ['actif' => true, 'ordre' => $i]
            );
        }

        $y = (int) date('Y');
        ExerciceFacturation::updateOrCreate(
            ['annee' => $y],
            [
                'libelle' => 'Exercice '.$y,
                'periode' => $y.'-'.$y,
                'date_debut' => $y.'-01-01',
                'date_fin' => $y.'-12-31',
                'actif' => true,
                'est_cloture' => false,
            ]
        );

        $groupeB = GroupeFacturation::where('code', 'B')->first();
        $groupeF = GroupeFacturation::where('code', 'F')->first();

        $articles = [
            ['nom' => 'Loyer mensuel', 'montant' => 150000, 'tax_group' => 'B', 'groupe_facturation_id' => $groupeB?->id],
            ['nom' => 'Frais de gestion', 'montant' => 18000, 'tax_group' => 'B', 'groupe_facturation_id' => $groupeB?->id],
            ['nom' => 'Part propriétaire', 'montant' => 120000, 'tax_group' => 'F', 'groupe_facturation_id' => $groupeF?->id],
        ];
        foreach ($articles as $article) {
            CaisseArticle::updateOrCreate(
                ['nom' => $article['nom']],
                $article + ['actif' => true, 'description' => '']
            );
        }

        ClientPhysique::updateOrCreate(
            ['ifu' => 'P0000000001'],
            ['nom' => 'Dupont', 'prenoms' => 'Jean', 'telephone' => '+22900000001', 'ville' => 'Cotonou', 'actif' => true]
        );
        ClientMorale::updateOrCreate(
            ['ifu' => 'M0000000001'],
            ['raison_sociale' => 'Resit Technologies SARL', 'telephone' => '+22900000002', 'ville' => 'Cotonou', 'actif' => true]
        );

        TypeAib::updateOrCreate(
            ['code' => 'AIB'],
            ['libelle' => 'Acompte sur impôt', 'taux' => 1, 'code_dgi' => 'AIB', 'actif' => true, 'par_defaut' => true, 'ordre' => 0]
        );
    }
}
