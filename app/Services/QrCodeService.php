<?php

namespace App\Services;

/**
 * Génération de QR codes en SVG à partir de bacon/bacon-qr-code
 * (déjà présent via Fortify). Le rendu SVG est directement embarquable
 * dans les PDF DomPDF.
 */
class QrCodeService
{
    public function svg(string $contenu, int $taille = 120): string
    {
        if ($contenu === '') {
            return '';
        }

        $writer = new \BaconQrCode\Writer(
            new \BaconQrCode\Renderer\ImageRenderer(
                new \BaconQrCode\Renderer\RendererStyle\RendererStyle($taille),
                new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
            )
        );

        return $writer->writeString($contenu);
    }

    /**
     * SVG encodé en base64, utile pour l'attribut src d'une balise img.
     */
    public function svgDataUri(string $contenu, int $taille = 120): string
    {
        $svg = $this->svg($contenu, $taille);

        return $svg === '' ? '' : 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}