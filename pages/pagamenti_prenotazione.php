<?php
include '../config.php';
session_start();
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
$error = "";

// Carichiamo i dettagli della prenotazione con PDO
$stmt_pren = $conn->prepare("
    SELECT p.*, o.Nome AS OspiteNome, o.Cognome AS OspiteCognome, c.NomeNumero AS CameraNome, c.PrezzoBaseNotte,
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

// Convertiamo date e calcoliamo notti
$checkin = strtotime($pren['DataCheckIn']);
$checkout = strtotime($pren['DataCheckOut']);
$notti = max(1, round(($checkout - $checkin) / 86400));

// Calcolo tariffe stagionali/weekend dinamiche per ciascun giorno di soggiorno
$costo_camera = 0;
for ($day = $checkin; $day < $checkout; $day += 86400) {
    $current_price = $pren['PrezzoBaseNotte'];
    $month = (int)date('m', $day);
    $dayOfWeek = (int)date('N', $day);
    
    // Maggiorazione Stagionale (+20% in Giugno, Luglio, Agosto, Dicembre)
    if (in_array($month, [6, 7, 8, 12])) {
        $current_price *= 1.20;
    }
    // Maggiorazione Weekend (+15% Venerdì e Sabato notte)
    if (in_array($dayOfWeek, [5, 6])) {
        $current_price *= 1.15;
    }
    $costo_camera += $current_price;
}

$costo_servizi = $pren['ServiziTotale'];

// Caricamento impostazioni tassa di soggiorno
$config_path = dirname(__DIR__) . '/config_impostazioni.json';
$tassa_imposta = 2.00;
if (file_exists($config_path)) {
    $settings = json_decode(file_get_contents($config_path), true);
    if (isset($settings['tassa_soggiorno'])) {
        $tassa_imposta = (float)$settings['tassa_soggiorno'];
    }
}

// Calcolo tassa soggiorno
$tassa_totale = 0;
if (!$pren['EsenteTassaSoggiorno']) {
    $tassa_totale = $notti * $pren['NumeroOspiti'] * $tassa_imposta;
}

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

// Gestione inserimento transazione con PDO
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['registra_pagamento'])) {
    $tipo = $_POST['Tipo'];
    $importo = (float)$_POST['Importo'];
    $metodo = $_POST['MetodoPagamento'];

    $stmt_insert = $conn->prepare("INSERT INTO `cassa/pagamenti` (ID_Prenotazione, DataOraPagamento, Tipo, Importo, MetodoPagamento)
                     VALUES (?, NOW(), ?, ?, ?)");
    
    try {
        if ($stmt_insert->execute([$id_prenotazione, $tipo, $importo, $metodo])) {
            header("Location: pagamenti_prenotazione.php?id=$id_prenotazione");
            exit;
        } else {
            $error = "Errore durante la registrazione del pagamento.";
        }
    } catch (PDOException $e) {
        $error = "Errore durante la registrazione del pagamento: " . $e->getMessage();
    }
}

// Gestione storno/cancellazione transazione con PDO
if (isset($_GET['elimina_transazione'])) {
    $id_transazione = (int)$_GET['elimina_transazione'];
    $stmt_del = $conn->prepare("DELETE FROM `cassa/pagamenti` WHERE ID_Transazione = ? AND ID_Prenotazione = ?");
    $stmt_del->execute([$id_transazione, $id_prenotazione]);
    header("Location: pagamenti_prenotazione.php?id=$id_prenotazione");
    exit;
}

// Carichiamo lo storico transazioni con PDO
$stmt_trans = $conn->prepare("SELECT * FROM `cassa/pagamenti` WHERE ID_Prenotazione = ? ORDER BY DataOraPagamento ASC");
$stmt_trans->execute([$id_prenotazione]);
$transazioni = $stmt_trans->fetchAll();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Cassa e Pagamenti</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <!-- Dettagli Prenotazione e Riepilogo Conto -->
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Cassa e Contabilità - Prenotazione #<?= $id_prenotazione ?></h5>
            <div class="d-flex align-items-center gap-2">
                <a href="stampa_ricevuta.php?id=<?= $id_prenotazione ?>" target="_blank" class="btn btn-insert btn-sm">
                    🖨 Stampa Ricevuta
                </a>
                <a href="prenotazioni.php" class="btn btn-edit btn-sm">Indietro a Prenotazioni</a>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-2">
                    <label class="form-label text-uppercase" style="font-size:0.75rem;">Ospite</label>
                    <p class="font-bold mb-0"><?= htmlspecialchars($pren['OspiteCognome'] . ' ' . $pren['OspiteNome']) ?></p>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-uppercase" style="font-size:0.75rem;">Camera</label>
                    <p class="font-bold text-accent-primary mb-0"><?= htmlspecialchars($pren['CameraNome']) ?></p>
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label text-uppercase" style="font-size:0.75rem;">Costo Camera</label>
                    <p class="font-semibold mb-0"><?= number_format($costo_camera, 2, ',', '.') ?> € <small class="text-soft">(<?= $notti ?> nt)</small></p>
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label text-uppercase" style="font-size:0.75rem;">Servizi Extra</label>
                    <p class="font-semibold mb-0"><?= number_format($costo_servizi, 2, ',', '.') ?> €</p>
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label text-uppercase" style="font-size:0.75rem;">Sconto / Promo</label>
                    <p class="font-semibold text-danger mb-0">
                        -<?= number_format($sconto, 2, ',', '.') ?> €
                        <?php if (!empty($codice_promo)): ?>
                            <small class="text-soft d-block" style="font-size:0.7rem;">Codice: <?= htmlspecialchars($codice_promo) ?></small>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-uppercase" style="font-size:0.75rem;">Tassa Soggiorno</label>
                    <p class="font-semibold mb-0">
                        <?= number_format($tassa_totale, 2, ',', '.') ?> € 
                        <?php if ($pren['EsenteTassaSoggiorno']): ?>
                            <span class="badge bg-success-soft text-success ms-1" style="font-size:0.7rem;">Esente</span>
                        <?php else: ?>
                            <small class="text-soft">(<?= $pren['NumeroOspiti'] ?> osp × <?= $tassa_imposta ?> €)</small>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <hr class="my-4">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h3 class="mb-0">Totale Conto Dovuto: <span class="text-accent-primary"><?= number_format($totale_dovuto, 2, ',', '.') ?> €</span></h3>
                </div>
            </div>
        </div>
    </div>

    <!-- Storico Transazioni Registrate -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Storico Incassi e Transazioni</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Data/Ora</th>
                            <th>Tipo Transazione</th>
                            <th>Metodo</th>
                            <th>Importo</th>
                            <th class="actions">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $totale_pagato = 0;
                        if (!empty($transazioni)): 
                            foreach ($transazioni as $t): 
                                if ($t['Tipo'] === 'Rimborso') {
                                    $totale_pagato -= $t['Importo'];
                                    $colore_tipo = 'bg-danger';
                                    $segno_importo = '-';
                                } else {
                                    $totale_pagato += $t['Importo'];
                                    $colore_tipo = $t['Tipo'] === 'Caparra' ? 'bg-primary' : 'bg-success';
                                    $segno_importo = '+';
                                }
                        ?>
                             <tr>
                                 <td><?= date('d/m/Y H:i', strtotime($t['DataOraPagamento'])) ?></td>
                                 <td>
                                     <span class="badge <?= $colore_tipo ?>"><?= htmlspecialchars($t['Tipo']) ?></span>
                                 </td>
                                 <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($t['MetodoPagamento']) ?></span></td>
                                 <td class="font-bold"><?= $segno_importo ?> <?= number_format($t['Importo'], 2, ',', '.') ?> €</td>
                                 <td class="actions">
                                     <a href="?id=<?= $id_prenotazione ?>&elimina_transazione=<?= $t['ID_Transazione'] ?>" class="btn btn-delete btn-sm" title="Rimuovi transazione" onclick="return confirm('Sei sicura di voler stornare questo pagamento?');">
                                         🗑 Storna
                                     </a>
                                 </td>
                             </tr>
                        <?php 
                            endforeach; 
                        else:
                        ?>
                             <tr>
                                 <td colspan="5" class="text-center text-soft">Nessun pagamento registrato per questa prenotazione.</td>
                             </tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-light">
                            <td colspan="3" class="text-end font-bold">Totale Versato ad Oggi:</td>
                            <td colspan="2" class="font-bold text-success" style="font-size:1.1rem;"><?= number_format($totale_pagato, 2, ',', '.') ?> €</td>
                        </tr>
                        <?php 
                        $differenza = $totale_dovuto - $totale_pagato;
                        if ($differenza > 0): 
                        ?>
                            <tr class="table-warning">
                                <td colspan="3" class="text-end font-bold text-dark">Saldo da Pagare:</td>
                                <td colspan="2" class="font-bold text-danger" style="font-size:1.1rem;"><?= number_format($differenza, 2, ',', '.') ?> €</td>
                            </tr>
                        <?php elseif ($differenza < 0): ?>
                            <tr class="table-info">
                                <td colspan="3" class="text-end font-bold">Credito / Da Rimborsare:</td>
                                <td colspan="2" class="font-bold text-primary" style="font-size:1.1rem;"><?= number_format(abs($differenza), 2, ',', '.') ?> €</td>
                            </tr>
                        <?php else: ?>
                            <tr class="table-success">
                                <td colspan="5" class="text-center font-bold text-uppercase text-success" style="font-size:1.05rem; letter-spacing:1px;">
                                    ✓ Prenotazione Saldata e Chiusa
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- Modulo Registra Pagamento -->
    <?php if ($differenza != 0): ?>
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Registra un nuovo Pagamento / Rimborso</h5>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= $error ?></div>
                <?php endif; ?>
                
                <form method="POST" class="row g-3 align-items-end">
                    <input type="hidden" name="registra_pagamento" value="1">
                    
                    <div class="col-md-4">
                        <label class="form-label">Tipo Transazione</label>
                        <select name="Tipo" class="form-select" required>
                            <?php if ($totale_pagato == 0): ?>
                                <option value="Caparra">Caparra (Acconto)</option>
                            <?php endif; ?>
                            <option value="Saldo" <?= $totale_pagato > 0 ? 'selected' : '' ?>>Saldo</option>
                            <?php if ($totale_pagato > $totale_dovuto): ?>
                                <option value="Rimborso">Rimborso</option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Importo (€)</label>
                        <!-- Precompiliamo l'importo con la differenza mancante per velocizzare la cassa -->
                        <input type="number" step="0.01" name="Importo" class="form-control" value="<?= max(0.01, round($differenza, 2)) ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Metodo di Pagamento</label>
                        <select name="MetodoPagamento" class="form-select" required>
                            <option value="Contanti">Contanti</option>
                            <option value="Carta">Carta (Pos)</option>
                            <option value="Bonifico">Bonifico Bancario</option>
                            <option value="PayPal">PayPal</option>
                        </select>
                    </div>

                    <div class="col-12 mt-4 d-flex justify-content-end">
                        <button type="submit" class="btn btn-insert">&#10010; Registra Transazione</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
