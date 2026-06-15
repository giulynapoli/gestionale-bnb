<?php
include '../config.php';
session_start();

// Controllo sessione e permessi
if (!isset($_SESSION['logged_in'])) {
    header("Location: ../login.php");
    exit;
}
if ($_SESSION['ruolo'] === 'Housekeeping') {
    header("Location: ../index.php?error=accesso_negato");
    exit;
}

if (!isset($_GET['id'])) {
    die("ID prenotazione mancante.");
}

$id_prenotazione = (int)$_GET['id'];

// Recupero dei dettagli della prenotazione
$stmt_pren = $conn->prepare("
    SELECT p.*, o.Nome AS OspiteNome, o.Cognome AS OspiteCognome, o.TipoDocumento, o.NumeroDocumento, o.Nazionalità, o.Email AS OspiteEmail, o.Telefono AS OspiteTelefono,
           c.NomeNumero AS CameraNome, c.PrezzoBaseNotte,
           (SELECT COALESCE(SUM(dp.PrezzoFinale * dp.Quantità), 0) FROM dettagli_prenotazione dp WHERE dp.ID_Prenotazione = p.ID_Prenotazione) AS ServiziTotale
    FROM prenotazioni p
    JOIN ospiti o ON p.ID_Ospite = o.ID_Ospite
    JOIN camere c ON p.ID_Camera = c.ID_Camere
    WHERE p.ID_Prenotazione = ?
");
$stmt_pren->execute([$id_prenotazione]);
$pren = $stmt_pren->fetch();

if (!$pren) {
    die("Prenotazione non trovata.");
}

// Recupero dei pagamenti registrati
$stmt_trans = $conn->prepare("SELECT * FROM `cassa/pagamenti` WHERE ID_Prenotazione = ? ORDER BY DataOraPagamento ASC");
$stmt_trans->execute([$id_prenotazione]);
$transazioni = $stmt_trans->fetchAll();

// Recupero dettagli servizi extra
$stmt_details = $conn->prepare("
    SELECT dp.*, se.NomeServizio, se.UnitàMisura
    FROM dettagli_prenotazione dp
    JOIN servizi_extra se ON dp.ID_Servizio = se.ID_Servizio
    WHERE dp.ID_Prenotazione = ?
");
$stmt_details->execute([$id_prenotazione]);
$servizi_dettagli = $stmt_details->fetchAll();

// Caricamento impostazioni generali del B&B
$config_path = dirname(__DIR__) . '/config_impostazioni.json';
$settings = [
    "bnb_name" => "GESTIONALE BNB",
    "bnb_email" => "info@gestionalebnb.it",
    "bnb_phone" => "+39 06 1234567",
    "bnb_address" => "Via dei Fiori 12, Roma",
    "tassa_soggiorno" => 2.00
];
if (file_exists($config_path)) {
    $settings = array_merge($settings, json_decode(file_get_contents($config_path), true));
}
$tassa_imposta = (float)$settings['tassa_soggiorno'];

// Calcolo notti e dynamic pricing della camera
$checkin = strtotime($pren['DataCheckIn']);
$checkout = strtotime($pren['DataCheckOut']);
$notti = max(1, round(($checkout - $checkin) / 86400));

$costo_camera = 0;
$breakdown_notti = [];
for ($day = $checkin; $day < $checkout; $day += 86400) {
    $current_price = (float)$pren['PrezzoBaseNotte'];
    $month = (int)date('m', $day);
    $dayOfWeek = (int)date('N', $day);
    $note_day = "";
    
    if (in_array($month, [6, 7, 8, 12])) {
        $current_price *= 1.20;
        $note_day .= "Alta Stagione (+20%)";
    }
    if (in_array($dayOfWeek, [5, 6])) {
        $current_price *= 1.15;
        if (!empty($note_day)) $note_day .= " + ";
        $note_day .= "Weekend (+15%)";
    }
    
    $costo_camera += $current_price;
    $breakdown_notti[] = [
        'data' => date('d/m/Y', $day),
        'prezzo' => $current_price,
        'note' => $note_day
    ];
}

// Calcolo tassa soggiorno
$tassa_totale = 0;
if (!$pren['EsenteTassaSoggiorno']) {
    $tassa_totale = $notti * $pren['NumeroOspiti'] * $tassa_imposta;
}

$costo_servizi = (float)$pren['ServiziTotale'];

// Sconti e Codici Promozionali
$sconto = 0;
$sconto_valore = (float)$pren['ScontoValore'];
$sconto_tipo = $pren['ScontoTipo'];
$codice_promo = $pren['CodicePromo'];

if ($sconto_valore > 0) {
    $stay_total = $costo_camera + $costo_servizi;
    if ($sconto_tipo === 'Percentuale') {
        $sconto = $stay_total * ($sconto_valore / 100);
    } else {
        $sconto = $sconto_valore;
    }
    if ($sconto > $stay_total) {
        $sconto = $stay_total;
    }
}

$totale_dovuto = ($costo_camera + $costo_servizi - $sconto) + $tassa_totale;

// Calcolo importi pagati e saldo
$totale_pagato = 0.0;
foreach ($transazioni as $t) {
    if ($t['Tipo'] === 'Rimborso') {
        $totale_pagato -= (float)$t['Importo'];
    } else {
        $totale_pagato += (float)$t['Importo'];
    }
}
$differenza = $totale_dovuto - $totale_pagato;
$is_saldata = (abs($differenza) < 0.01);
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Ricevuta Fiscale B&B - Prenotazione #<?= $id_prenotazione ?></title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: #ffffff;
            color: #1e293b;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            font-size: 0.9rem;
            padding: 30px 15px;
        }
        .invoice-box {
            max-width: 800px;
            margin: auto;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 40px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
            position: relative;
        }
        .invoice-header {
            border-bottom: 2px solid #f1f5f9;
            padding-bottom: 25px;
            margin-bottom: 30px;
        }
        .logo-text {
            font-size: 1.6rem;
            font-weight: 800;
            color: #e11d48;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }
        .meta-label {
            font-size: 0.75rem;
            text-transform: uppercase;
            font-weight: 700;
            color: #64748b;
        }
        .meta-val {
            font-weight: 600;
        }
        .table-invoice th {
            background-color: #f8fafc;
            color: #64748b;
            font-weight: 700;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #e2e8f0;
            padding: 12px;
        }
        .table-invoice td {
            padding: 12px;
            border-bottom: 1px solid #f1f5f9;
        }
        .total-row {
            font-weight: 700;
            font-size: 1.05rem;
            background-color: #faf5f5;
        }
        .watermark-saldata {
            position: absolute;
            top: 150px;
            right: 40px;
            border: 4px solid #10b981;
            color: #10b981;
            font-weight: 900;
            font-size: 2.2rem;
            padding: 10px 25px;
            border-radius: 8px;
            transform: rotate(10deg);
            opacity: 0.25;
            user-select: none;
            letter-spacing: 2px;
        }
        .no-print-bar {
            max-width: 800px;
            margin: 0 auto 20px auto;
            display: flex;
            justify-content: space-between;
        }
        @media print {
            body {
                padding: 0;
            }
            .invoice-box {
                border: none;
                box-shadow: none;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .watermark-saldata {
                opacity: 0.4;
            }
        }
    </style>
</head>
<body>

<!-- BARRA STRUMENTI VISIBILE SOLO IN PAGINA BROWSER (NON IN STAMPA) -->
<div class="no-print-bar no-print">
    <a href="pagamenti_prenotazione.php?id=<?= $id_prenotazione ?>" class="btn btn-secondary btn-sm">&larr; Torna alla Cassa</a>
    <div>
        <button onclick="window.print()" class="btn btn-danger btn-sm me-1">🖨 Stampa Documento</button>
        <button onclick="window.close()" class="btn btn-outline-dark btn-sm">Chiudi</button>
    </div>
</div>

<div class="invoice-box">
    
    <!-- Watermark Ricevuta Saldata -->
    <?php if ($is_saldata): ?>
        <div class="watermark-saldata">SALDATA</div>
    <?php endif; ?>

    <div class="invoice-header row align-items-center">
        <div class="col-md-6 col-sm-12">
            <div class="logo-text"><?= htmlspecialchars($settings['bnb_name']) ?></div>
            <div style="font-size: 0.85rem; color: #64748b;">
                <?= htmlspecialchars($settings['bnb_address']) ?><br>
                Tel: <?= htmlspecialchars($settings['bnb_phone']) ?><br>
                Email: <?= htmlspecialchars($settings['bnb_email']) ?>
            </div>
        </div>
        <div class="col-md-6 col-sm-12 text-md-end mt-3 mt-md-0">
            <h4 class="font-bold mb-1">RICEVUTA FISCALE</h4>
            <div class="text-soft">
                <span class="meta-label">Num. Documento:</span> <span class="meta-val">#<?= $id_prenotazione ?>/<?= date('Y', $checkin) ?></span><br>
                <span class="meta-label">Data emissione:</span> <span class="meta-val"><?= date('d/m/Y') ?></span>
            </div>
        </div>
    </div>

    <!-- Info Cliente e Soggiorno -->
    <div class="row mb-4">
        <div class="col-6">
            <div class="meta-label mb-1">Intestatario / Cliente</div>
            <div class="meta-val" style="font-size:1rem;"><?= htmlspecialchars($pren['OspiteCognome'] . ' ' . $pren['OspiteNome']) ?></div>
            <div style="font-size: 0.85rem; color: #64748b;">
                Nazionalità: <?= htmlspecialchars($pren['Nazionalità']) ?><br>
                Doc: <?= htmlspecialchars($pren['TipoDocumento']) ?> - <?= htmlspecialchars($pren['NumeroDocumento']) ?><br>
                Email: <?= htmlspecialchars($pren['OspiteEmail'] ?? '-') ?>
            </div>
        </div>
        <div class="col-6 text-end">
            <div class="meta-label mb-1">Dettagli del Soggiorno</div>
            <div>Camera: <span class="meta-val text-danger"><?= htmlspecialchars($pren['CameraNome']) ?></span></div>
            <div style="font-size: 0.85rem; color: #64748b;">
                Check-in: <?= date('d/m/Y', $checkin) ?> (dalle <?= htmlspecialchars($settings['checkin_time']) ?>)<br>
                Check-out: <?= date('d/m/Y', $checkout) ?> (entro le <?= htmlspecialchars($settings['checkout_time']) ?>)<br>
                Durata: <?= $notti ?> nott<?= $notti > 1 ? 'i' : 'a' ?> • Ospiti: <?= $pren['NumeroOspiti'] ?>
            </div>
        </div>
    </div>

    <!-- Tabella Elementi Fatturati -->
    <table class="table table-invoice mb-4">
        <thead>
            <tr>
                <th>Descrizione Dettaglio Servizi / Camere</th>
                <th class="text-center">Quantità / Notti</th>
                <th class="text-end">Prezzo Unitario</th>
                <th class="text-end">Totale Lordo</th>
            </tr>
        </thead>
        <tbody>
            <!-- Soggiorno in Camera -->
            <tr>
                <td>
                    <strong>Soggiorno Camera - <?= htmlspecialchars($pren['CameraNome']) ?></strong>
                    <br><small class="text-soft">Calcolo tariffe giornaliere (inclusi sconti, stagionalità o weekend)</small>
                </td>
                <td class="text-center"><?= $notti ?></td>
                <td class="text-end"><?= number_format($costo_camera / $notti, 2, ',', '.') ?> €</td>
                <td class="text-end font-semibold"><?= number_format($costo_camera, 2, ',', '.') ?> €</td>
            </tr>

            <!-- Servizi Extra -->
            <?php if (count($servizi_dettagli) > 0): ?>
                <?php foreach ($servizi_dettagli as $s): 
                    $subtot = (float)$s['PrezzoFinale'] * (int)$s['Quantità'];
                ?>
                    <tr>
                        <td>
                            <strong>Servizio Extra: <?= htmlspecialchars($s['NomeServizio']) ?></strong>
                            <br><small class="text-soft">Addebito <?= htmlspecialchars($s['UnitàMisura']) ?></small>
                        </td>
                        <td class="text-center"><?= $s['Quantità'] ?></td>
                        <td class="text-end"><?= number_format($s['PrezzoFinale'], 2, ',', '.') ?> €</td>
                        <td class="text-end font-semibold"><?= number_format($subtot, 2, ',', '.') ?> €</td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>

            <!-- Tassa di Soggiorno -->
            <?php if ($tassa_totale > 0): ?>
                <tr>
                    <td>
                        <strong>Imposta di Soggiorno Comunale</strong>
                        <br><small class="text-soft">Esclusi soggetti esenti - <?= $pren['NumeroOspiti'] ?> osp. × <?= $notti ?> notti × <?= number_format($tassa_imposta, 2, ',', '.') ?> €</small>
                    </td>
                    <td class="text-center"><?= $notti * $pren['NumeroOspiti'] ?></td>
                    <td class="text-end"><?= number_format($tassa_imposta, 2, ',', '.') ?> €</td>
                    <td class="text-end font-semibold"><?= number_format($tassa_totale, 2, ',', '.') ?> €</td>
                </tr>
            <?php elseif ($pren['EsenteTassaSoggiorno']): ?>
                <tr>
                    <td colspan="4" class="text-soft" style="font-size:0.8rem; font-style:italic;">
                        * Esenzione da Imposta di Soggiorno Comunale applicata per requisiti anagrafici o autocertificazione.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Riepilogo Finanziario -->
    <div class="row justify-content-end mb-4">
        <div class="col-md-6 col-sm-12">
            <table class="table table-bordered mb-0" style="font-size:0.85rem;">
                <tr>
                    <td class="text-end text-soft">Costo Camera Totale:</td>
                    <td class="text-end font-semibold" style="width:130px;"><?= number_format($costo_camera, 2, ',', '.') ?> €</td>
                </tr>
                <?php if ($costo_servizi > 0): ?>
                    <tr>
                        <td class="text-end text-soft">Servizi Extra Totale:</td>
                        <td class="text-end font-semibold"><?= number_format($costo_servizi, 2, ',', '.') ?> €</td>
                    </tr>
                <?php endif; ?>
                <?php if ($sconto > 0): ?>
                    <tr>
                        <td class="text-end text-soft">
                            Sconto <?= !empty($codice_promo) ? '(' . htmlspecialchars($codice_promo) . ')' : '' ?>:
                        </td>
                        <td class="text-end font-semibold text-danger">-<?= number_format($sconto, 2, ',', '.') ?> €</td>
                    </tr>
                <?php endif; ?>
                <?php if ($tassa_totale > 0): ?>
                    <tr>
                        <td class="text-end text-soft">Tassa di Soggiorno:</td>
                        <td class="text-end font-semibold"><?= number_format($tassa_totale, 2, ',', '.') ?> €</td>
                    </tr>
                <?php endif; ?>
                <tr class="total-row">
                    <td class="text-end">Totale Dovuto Documento:</td>
                    <td class="text-end text-danger"><?= number_format($totale_dovuto, 2, ',', '.') ?> €</td>
                </tr>
                <tr>
                    <td class="text-end text-success font-bold">Importo Versato (Incassato):</td>
                    <td class="text-end text-success font-bold"><?= number_format($totale_pagato, 2, ',', '.') ?> €</td>
                </tr>
                <tr class="table-light">
                    <td class="text-end font-bold"><?= $differenza >= 0 ? "Saldo Rimanente da Pagare:" : "Credito / Rimborso Cliente:" ?></td>
                    <td class="text-end font-bold <?= $is_saldata ? 'text-success' : ($differenza > 0 ? 'text-danger' : 'text-primary') ?>">
                        <?= number_format(abs($differenza), 2, ',', '.') ?> €
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <!-- Dettaglio Pagamenti Effettuati -->
    <?php if (count($transazioni) > 0): ?>
        <div class="mt-4">
            <div class="meta-label mb-2">Transazioni di Pagamento Associate</div>
            <div class="table-responsive">
                <table class="table align-middle" style="font-size:0.8rem;">
                    <thead class="table-light">
                        <tr>
                            <th>Data Pagamento</th>
                            <th>Tipo</th>
                            <th>Metodo Pagamento</th>
                            <th class="text-end">Importo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($transazioni as $t): ?>
                            <tr>
                                <td><?= date('d/m/Y H:i', strtotime($t['DataOraPagamento'])) ?></td>
                                <td><?= htmlspecialchars($t['Tipo']) ?></td>
                                <td><?= htmlspecialchars($t['MetodoPagamento']) ?></td>
                                <td class="text-end font-semibold <?= $t['Tipo'] === 'Rimborso' ? 'text-danger' : 'text-success' ?>">
                                    <?= $t['Tipo'] === 'Rimborso' ? '-' : '+' ?> <?= number_format($t['Importo'], 2, ',', '.') ?> €
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Note e Calce -->
    <div class="mt-5 pt-3 text-center text-soft border-top" style="font-size: 0.75rem;">
        Vi ringraziamo per aver soggiornato presso di noi.<br>
        Documento emesso in conformità con le norme fiscali vigenti.
    </div>

</div>

<!-- Comando di auto-stampa all'apertura -->
<script>
    window.onload = function() {
        // Avvia la stampa automatica dopo un leggero delay per consentire il rendering completo
        setTimeout(function() {
            window.print();
        }, 300);
    };
</script>
</body>
</html>
