<?php

namespace App\Services\Dgi;

/**
 * Contrat minimal du client e-MCF (DGI).
 *
 * Toutes les méthodes renvoient le JSON décodé tel que fourni par l'API DGI
 * (ou par le simulateur). En cas d'erreur métier, la réponse contient
 * `errorCode` et `errorDesc`.
 */
interface DgiClientInterface
{
    /**
     * État du service / des demandes en attente.
     *
     * @return array<string, mixed>
     */
    public function statut(): array;

    /**
     * Soumet une facture (statut brouillon côté DGI).
     *
     * @param  array<string, mixed>  $invoiceData
     * @return array<string, mixed>
     */
    public function soumettreFacture(array $invoiceData): array;

    /**
     * Finalise une facture : confirmation ou annulation.
     *
     * @return array<string, mixed>
     */
    public function finaliserFacture(string $uid, string $action): array;

    /**
     * Détails d'une facture en attente.
     *
     * @return array<string, mixed>
     */
    public function detailsFactureEnAttente(string $uid): array;

    /**
     * Référentiel des groupes de taxe.
     *
     * @return array<string, mixed>
     */
    public function taxGroups(): array;

    /**
     * Référentiel des types de facture.
     *
     * @return array<string, mixed>
     */
    public function invoiceTypes(): array;

    /**
     * Référentiel des types de paiement.
     *
     * @return array<string, mixed>
     */
    public function paymentTypes(): array;
}
