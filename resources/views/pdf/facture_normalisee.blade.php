<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $titre }} {{ $facture->reference }}</title>
    <style>
        @page {
            margin: 25px 30px 170px 30px;
        }
        * {
            box-sizing: border-box;
            color: #000;
        }
        body {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            font-size: 11px;
            line-height: 1.35;
            margin: 0;
            padding: 0;
        }
        .bold { font-weight: bold; }
        .center { text-align: center; }
        .right { text-align: right; }
        .left { text-align: left; }

        table.top-box {
            width: 100%;
            border-collapse: collapse;
            border: 1.5px solid #000;
            margin-bottom: 12px;
        }
        table.top-box td.top-box-cell {
            padding: 8px 12px;
            vertical-align: top;
            border: none;
        }
        .top-box .scp-header { font-size: 11.5px; line-height: 1.35; }
        .top-box .separator { border-top: 1.5px solid #000; margin: 8px 0; }
        .top-box .client-infos { font-size: 11px; line-height: 1.45; }

        .facture-title { font-size: 14px; font-weight: bold; margin-bottom: 6px; }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
            margin-bottom: 10px;
        }
        .meta-table td { padding: 3px 0; vertical-align: top; }

        table.items-table { width: 100%; border-collapse: collapse; font-size: 10.5px; }
        table.items-table th,
        table.items-table td { border: 1px solid #000; padding: 6px 8px; }
        table.items-table th { font-weight: bold; font-size: 11px; }

        table.tax-summary-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5px;
            margin-top: 8px;
        }
        table.tax-summary-table td { border: 1px solid #000; padding: 6px 8px; }

        .net-a-payer-container { width: 100%; border-collapse: collapse; margin-top: -1px; }
        .net-a-payer-container td { vertical-align: top; }
        .net-a-payer-box { width: 100%; border: 1.5px solid #000; border-collapse: collapse; }
        .net-a-payer-box td { padding: 25px 12px; vertical-align: middle; }

        .footer-wrap { position: absolute; bottom: -125px; left: 0; right: 0; }
        .footer-section { width: 100%; border-collapse: collapse; margin-top: 0; }
        .footer-section td { vertical-align: top; }
        .dgi-security-box { width: 100%; border: 1.5px solid #000; border-collapse: collapse; }
        .dgi-security-box td { padding: 4px; }

        .fixed-print-line {
            position: fixed;
            bottom: -155px;
            left: 0;
            right: 0;
            font-size: 8.5px;
            color: #333;
        }
        .fixed-print-line table { width: 100%; border-top: 1px solid #bbb; padding-top: 3px; }
    </style>
</head>
<body>

    @php
        $isAvoir = $titre === 'FACTURE D\'AVOIR';
        $isNormalisee = $titre === 'FACTURE NORMALISÉE';
    @endphp

    <table class="top-box">
        <tr>
            <td class="top-box-cell">
                <div class="scp-header">
                    @if(!empty($configuration?->shop_name))
                        <div class="bold" style="font-size: 12px;">{{ $configuration->shop_name }}</div>
                        <div>{{ $configuration->shop_address }}</div>
                        @if(!empty($configuration->ifu))
                            <div>IFU : {{ $configuration->ifu }}</div>
                        @endif
                    @else
                        <div class="bold" style="font-size: 12px;">Resit Technologies</div>
                        <div>Cotonou, Bénin</div>
                    @endif
                </div>

                <div class="separator"></div>

                <div class="client-infos">
                    <div class="bold" style="font-size: 11.5px; margin-bottom: 2px;">INFOS CLIENT</div>
                    <div><span class="bold">NOM :</span> {{ $nomClient ?: 'Non spécifié' }}</div>
                    <div><span class="bold">IFU :</span> {{ $ifuClient ?: '-' }}</div>
                    @if(!empty($adresseClient))
                        <div>{{ $adresseClient }}</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <div class="facture-title">{{ $titre }}</div>

    <table class="meta-table">
        <tr>
            <td style="width: 38%;">
                <span class="bold">N° de facture :</span> &nbsp; {{ $facture->reference }}
            </td>
            <td style="width: 40%;">
                <span class="bold">Caissière :</span> &nbsp; {{ $caissiere }}
            </td>
            <td style="width: 22%;" class="right">
                <span class="bold">{{ !empty($facture->date_emission) ? \Carbon\Carbon::parse($facture->date_emission)->format('d/m/Y') : now()->format('d/m/Y') }}</span>
            </td>
        </tr>
        <tr>
            <td colspan="3" style="padding-top: 4px; padding-bottom: 2px;">
                <span class="bold">Intitulé :</span> &nbsp; {{ $facture->objet ?: '-' }}
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 4%;" class="center">N°</th>
                <th style="width: 51%;" class="left">Description</th>
                <th style="width: 8%;" class="center">Quantité</th>
                <th style="width: 7%;" class="center">Unité</th>
                <th style="width: 15%;" class="right">P.U. T.T.C.</th>
                <th style="width: 15%;" class="right">TOTAL T.T.C.</th>
            </tr>
        </thead>
        <tbody>
            @forelse($facture->lignes as $index => $ligne)
                @php
                    $qte = (float) $ligne->quantite;
                    $ttc = (float) $ligne->montant_ttc;
                    $puTtc = $qte > 0 ? ($ttc / $qte) : (float) $ligne->prix_unitaire;
                    $taxGrp = strtoupper((string) ($ligne->tax_group ?: 'F'));
                    $designation = $ligne->designation;
                    if (!str_contains($designation, '(' . $taxGrp . ')')) {
                        $designation .= ' (' . $taxGrp . ')';
                    }
                @endphp
                <tr>
                    <td class="center">{{ $index + 1 }}</td>
                    <td class="left">{{ $designation }}</td>
                    <td class="center">{{ $qte == (int) $qte ? (int) $qte : number_format($qte, 2, ',', ' ') }}</td>
                    <td class="center">{{ $ligne->unite ?? '' }}</td>
                    <td class="right">{{ $isAvoir ? '-' . number_format(abs($puTtc), 0, ',', ' ') : number_format($puTtc, 0, ',', ' ') }}</td>
                    <td class="right">{{ $isAvoir ? '-' . number_format(abs($ttc), 0, ',', ' ') : number_format($ttc, 0, ',', ' ') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="center">Aucune ligne de facture</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="tax-summary-table">
        <tr>
            <td style="width: 55%; border: 1px solid #000;">&nbsp;</td>
            <td style="width: 15%; border: 1px solid #000;" class="right bold">Valeur Taxe</td>
            <td style="width: 15%; border: 1px solid #000;" class="right bold">Valeur HT</td>
            <td style="width: 15%; border: 1px solid #000;" class="right bold">Total</td>
        </tr>
        @foreach($groupesTaxes as $grp)
            <tr>
                <td style="width: 55%; border: 1px solid #000; padding-right: 12px;" class="right bold">
                    TOTAL HT [{{ $grp['groupe'] }}]{{ $grp['taux'] > 0 ? ' ' . (int)$grp['taux'] . '%' : '' }}
                </td>
                <td style="width: 15%; border: 1px solid #000;" class="right">
                    {{ $isAvoir ? '-' . number_format(abs($grp['taxe']), 0, ',', ' ') : number_format($grp['taxe'], 0, ',', ' ') }}
                </td>
                <td style="width: 15%; border: 1px solid #000;" class="right">
                    {{ $isAvoir ? '-' . number_format(abs($grp['ht']), 0, ',', ' ') : number_format($grp['ht'], 0, ',', ' ') }}
                </td>
                <td style="width: 15%; border: 1px solid #000;" class="right bold">
                    {{ $isAvoir ? '-' . number_format(abs($grp['ttc']), 0, ',', ' ') : number_format($grp['ttc'], 0, ',', ' ') }}
                </td>
            </tr>
        @endforeach
        @if((float) ($facture->montant_aib ?? 0) > 0)
            <tr>
                <td style="width: 55%; border: 1px solid #000; padding-right: 12px;" class="right bold">
                    AIB {{ (float) $facture->taux_aib }}%
                </td>
                <td style="width: 15%; border: 1px solid #000;" class="right">
                    {{ $isAvoir ? '-' . number_format(abs((float) $facture->montant_aib), 0, ',', ' ') : number_format((float) $facture->montant_aib, 0, ',', ' ') }}
                </td>
                <td style="width: 15%; border: 1px solid #000;" class="right">-</td>
                <td style="width: 15%; border: 1px solid #000;" class="right bold">
                    {{ $isAvoir ? '-' . number_format(abs((float) $facture->montant_aib), 0, ',', ' ') : number_format((float) $facture->montant_aib, 0, ',', ' ') }}
                </td>
            </tr>
        @endif
    </table>

    <table class="net-a-payer-container">
        <tr>
            <td style="width: 55%; padding-right: 15px; padding-top: 8px; font-size: 11px; line-height: 1.45;">
                Arrêté la présente facture à la somme de :
                <span class="bold" style="text-transform: lowercase;">{{ $montantEnLettres }}</span>
                ({{ $isAvoir ? '-' : '' }}{{ number_format($facture->montant_total, 0, ',', ' ') }}) Francs CFA
            </td>
            <td style="width: 45%;">
                <table class="net-a-payer-box">
                    <tr>
                        <td class="left bold" style="font-size: 12.5px;">Net à payer :</td>
                        <td class="right bold" style="font-size: 15.5px;">
                            {{ $isAvoir ? '-' . number_format(abs($facture->montant_total), 0, ',', ' ') : number_format($facture->montant_total, 0, ',', ' ') }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="footer-wrap">
        <table class="footer-section">
            @if($isNormalisee || $isAvoir)
                <tr>
                    <td style="width: 45%; vertical-align: top;">
                        <div class="bold" style="font-size: 11.5px; text-decoration: underline; margin-bottom: 4px;">
                            Pour la {{ $configuration?->shop_name ?? 'Resit Technologies' }}
                        </div>
                        <div class="bold" style="font-size: 11.5px; margin-bottom: 65px;">
                            La caissière
                        </div>
                        <div class="bold" style="font-size: 12px;">
                            {{ $caissiere }}
                        </div>
                    </td>

                    <td style="width: 55%; vertical-align: top;">
                        <table class="dgi-security-box">
                            <tr>
                                <td style="width: 44%; text-align: center; vertical-align: middle; border-right: 1px solid #000; padding: 4px;">
                                    @if(!empty($qrCodeDataUri))
                                        <img src="{{ $qrCodeDataUri }}" width="85" height="85" style="display: block; margin: 0 auto;" />
                                    @endif
                                </td>
                                <td style="width: 56%; vertical-align: middle; padding: 4px 6px;">
                                    <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
                                        <tr>
                                            <td class="bold" style="padding: 2px 0;">NIM</td>
                                            <td class="right" style="padding: 2px 0;">
                                                {{ $normalisation?->e_mcf_nim ?? ($configuration?->nim ?? '-') }}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="bold" style="padding: 2px 0;">Compteur</td>
                                            <td class="right" style="padding: 2px 0;">
                                                {{ $normalisation?->counters ?? '-' }}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="bold" style="padding: 2px 0;">Date</td>
                                            <td class="right" style="padding: 2px 0;">
                                                {{ $dateDgi }}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="bold" style="padding: 2px 0;">Heure</td>
                                            <td class="right" style="padding: 2px 0;">
                                                {{ $heureDgi }}
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="2" style="border-top: 1px solid #000; padding: 4px 8px; font-size: 9px; font-weight: bold; word-break: break-all;">
                                    Code MECeF/DGI : {{ $normalisation?->code_meccef_dgi ?? '-' }}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            @else
                <tr>
                    <td style="width: 50%; vertical-align: top; text-align: left;">
                        <div class="bold" style="font-size: 11.5px; text-decoration: underline; margin-bottom: 4px;">
                            Pour la {{ $configuration?->shop_name ?? 'Resit Technologies' }}
                        </div>
                        <div class="bold" style="font-size: 11.5px; margin-bottom: 80px;">
                            La caissière
                        </div>
                        <div class="bold" style="font-size: 12px;">
                            {{ $caissiere }}
                        </div>
                    </td>
                    <td style="width: 50%;"></td>
                </tr>
            @endif
        </table>
    </div>

    <div class="fixed-print-line">
        <table>
            <tr>
                <td class="left">
                    Imprimé le {{ now()->format('d/m/Y à H:i:s') }}
                </td>
                <td class="right bold">
                    ResitFacturation
                </td>
            </tr>
        </table>
    </div>

</body>
</html>
