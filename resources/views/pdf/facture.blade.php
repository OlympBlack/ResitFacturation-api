<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Facture {{ $facture->reference }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; margin: 40px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        .muted { color: #666; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        th, td { border: 1px solid #ccc; padding: 8px; font-size: 13px; text-align: left; }
        th { background: #f4f4f4; }
        .right { text-align: right; }
        .totals { margin-top: 16px; width: 320px; margin-left: auto; }
        .totals td { border: none; padding: 4px 8px; }
        @media print { .no-print { display: none; } body { margin: 12px; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:16px;">
        <button onclick="window.print()">Imprimer / PDF</button>
    </div>

    <h1>Facture {{ $facture->reference }}</h1>
    <div class="muted">
        Date d'émission : {{ optional($facture->date_emission)->format('d/m/Y') ?? '-' }}<br>
        Type : {{ $facture->typeFacture->libelle ?? '-' }}<br>
        Client : {{ $clientNom }}
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Désignation</th>
                <th class="right">Qté</th>
                <th class="right">P.U. HT</th>
                <th class="right">TVA %</th>
                <th class="right">Montant TVA</th>
                <th class="right">Montant TTC</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($facture->lignes as $index => $ligne)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $ligne->designation }}</td>
                    <td class="right">{{ (float) $ligne->quantite }}</td>
                    <td class="right">{{ $money($ligne->montant_ht) }}</td>
                    <td class="right">{{ (float) $ligne->taux_tva }}</td>
                    <td class="right">{{ $money($ligne->montant_tva) }}</td>
                    <td class="right">{{ $money($ligne->montant_ttc) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Montant HT</td><td class="right">{{ $money($facture->montant_ht) }}</td></tr>
        <tr><td>TVA</td><td class="right">{{ $money($facture->tva) }}</td></tr>
        <tr><td>Montant TTC</td><td class="right">{{ $money($facture->montant_ttc) }}</td></tr>
        <tr><td>Frais de gestion</td><td class="right">{{ $money($facture->frais_gestion) }}</td></tr>
    </table>
</body>
</html>
