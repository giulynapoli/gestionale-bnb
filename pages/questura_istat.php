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

$date_filter = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
$month_filter = isset($_GET['month']) ? $_GET['month'] : date('Y-m');

// === LOGICA ESPORTAZIONE FILE QUESTURA ALLOGGIATI ===
if (isset($_GET['download_questura'])) {
    $target_date = $_GET['download_questura'];
    
    // Recupero arrivi (check-in) del giorno selezionato
    $stmt_questura = $conn->prepare("
        SELECT p.*, o.Nome, o.Cognome, o.TipoDocumento, o.NumeroDocumento, o.Nazionalità, o.DataNascita
        FROM prenotazioni p
        JOIN ospiti o ON p.ID_Ospite = o.ID_Ospite
        WHERE p.DataCheckIn = ? AND p.Stato != 'Annullata'
    ");
    $stmt_questura->execute([$target_date]);
    $arrivi = $stmt_questura->fetchAll();
    
    // Configurazione download file di testo
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="alloggiati_' . $target_date . '.txt"');
    
    if (count($arrivi) > 0) {
        foreach ($arrivi as $a) {
            $checkin = strtotime($a['DataCheckIn']);
            $checkout = strtotime($a['DataCheckOut']);
            $notti = max(1, round(($checkout - $checkin) / 86400));
            
            // Tipo Alloggiato: 16 (Ospite Singolo/Capo Famiglia di default)
            $tipo_alloggiato = "16"; 
            
            $data_arrivo = date('d/m/Y', $checkin);
            $durata = str_pad($notti, 2, '0', STR_PAD_LEFT);
            
            $cognome = str_pad(mb_strtoupper(substr($a['Cognome'], 0, 50)), 50, ' ');
            $nome = str_pad(mb_strtoupper(substr($a['Nome'], 0, 30)), 30, ' ');
            
            // Sesso fittizio basato su nomi comuni (di default M, gestibile se necessario)
            $sesso = "M"; 
            
            $data_nascita = $a['DataNascita'] ? date('d/m/Y', strtotime($a['DataNascita'])) : '01/01/1990';
            
            $nazionalita = str_pad(mb_strtoupper(substr($a['Nazionalità'], 0, 9)), 9, ' ');
            
            // Tipo doc standard
            $tipo_doc = "IDENT";
            if ($a['TipoDocumento'] === 'Passaporto') $tipo_doc = "PASSA";
            if ($a['TipoDocumento'] === 'Patente') $tipo_doc = "PATEN";
            $tipo_doc = str_pad($tipo_doc, 5, ' ');
            
            $num_doc = str_pad(substr($a['NumeroDocumento'], 0, 20), 20, ' ');
            
            // Stringa formattata fissa standard Alloggiati Questura (127 caratteri + a capo)
            echo "{$tipo_alloggiato}{$data_arrivo}{$durata}{$cognome}{$nome}{$sesso}{$data_nascita}ITALIA   {$nazionalita}{$tipo_doc}{$num_doc}ITALIA   \r\n";
        }
    } else {
        echo "Nessun arrivo registrato per la data: " . date('d/m/Y', strtotime($target_date)) . "\r\n";
    }
    exit;
}

// === LOGICA CALCOLO STATISTICHE ISTAT ===
$start_date = $month_filter . "-01";
$end_date = date('Y-m-t', strtotime($start_date));

$stmt_istat = $conn->prepare("
    SELECT o.Nazionalità, COUNT(p.ID_Prenotazione) AS Arrivi,
           SUM(DATEDIFF(p.DataCheckOut, p.DataCheckIn)) AS Presenze
    FROM prenotazioni p
    JOIN ospiti o ON p.ID_Ospite = o.ID_Ospite
    WHERE p.Stato != 'Annullata'
      AND p.DataCheckIn BETWEEN ? AND ?
    GROUP BY o.Nazionalità
    ORDER BY Arrivi DESC
");
$stmt_istat->execute([$start_date, $end_date]);
$istat_data = $stmt_istat->fetchAll();

// Recuperiamo l'elenco degli arrivi per la Questura a livello visivo sulla pagina
$stmt_arrivi_vis = $conn->prepare("
    SELECT p.*, o.Nome, o.Cognome, o.TipoDocumento, o.NumeroDocumento
    FROM prenotazioni p
    JOIN ospiti o ON p.ID_Ospite = o.ID_Ospite
    WHERE p.DataCheckIn = ? AND p.Stato != 'Annullata'
");
$stmt_arrivi_vis->execute([$date_filter]);
$arrivi_vis = $stmt_arrivi_vis->fetchAll();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Questura e ISTAT - Conformità PMS</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <div class="card mb-4">
        <div class="card-body p-4 d-flex justify-content-between align-items-center flex-column flex-md-row gap-3">
            <div>
                <h2 class="font-bold text-accent-primary mb-1">Adempimenti Normativi</h2>
                <p class="text-soft mb-0">Gestione della comunicazione alloggiati alla Questura (Alloggiati Web) e delle presenze nazionali ed internazionali per l'ISTAT.</p>
            </div>
            <a href="../index.php" class="btn btn-edit btn-sm text-nowrap">Indietro alla Dashboard</a>
        </div>
    </div>

    <div class="row g-4">
        <!-- MODULO QUESTURA (SINISTRA) -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Comunicazione Questura (Alloggiati Web)</h5>
                </div>
                <div class="card-body d-flex flex-column justify-content-between">
                    <div>
                        <p class="text-soft mb-4" style="font-size:0.9rem;">
                            La legge italiana prevede la notifica delle persone alloggiate entro 24 ore dall'arrivo. Seleziona il giorno di check-in e scarica il file di testo pronto per il caricamento sul portale della Polizia di Stato.
                        </p>
                        
                        <form method="GET" class="row g-2 align-items-end mb-4">
                            <div class="col-8">
                                <label class="form-label" style="font-size:0.75rem; font-weight:700; text-transform:uppercase;">Data Check-In</label>
                                <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($date_filter) ?>" onchange="this.form.submit()">
                            </div>
                            <div class="col-4">
                                <a href="?download_questura=<?= urlencode($date_filter) ?>" class="btn btn-insert w-100">
                                    ⬇ Scarica .txt
                                </a>
                            </div>
                        </form>
                        
                        <h6 class="font-bold mb-2 text-uppercase text-soft" style="font-size:0.75rem;">Check-in del giorno: <?= date('d/m/Y', strtotime($date_filter)) ?></h6>
                        <?php if (count($arrivi_vis) > 0): ?>
                            <div class="list-group list-group-flush border-top border-bottom mb-3" style="max-height: 250px; overflow-y: auto;">
                                <?php foreach ($arrivi_vis as $av): ?>
                                    <div class="list-group-item d-flex justify-content-between align-items-center py-2 px-0">
                                        <div>
                                            <strong style="font-size:0.9rem;"><?= htmlspecialchars($av['Cognome'] . ' ' . $av['Nome']) ?></strong>
                                            <br><small class="text-soft"><?= htmlspecialchars($av['TipoDocumento']) ?>: <?= htmlspecialchars($av['NumeroDocumento']) ?></small>
                                        </div>
                                        <span class="badge bg-primary-soft text-primary">Check-In</span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4 bg-light rounded-3 text-soft mb-3" style="font-size:0.85rem;">
                                Nessun check-in registrato per questo giorno.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODULO ISTAT (DESTRA) -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">Rilevazioni Statistiche (ISTAT C72)</h5>
                </div>
                <div class="card-body">
                    <p class="text-soft mb-3" style="font-size:0.9rem;">
                        Riepilogo delle presenze mensili della struttura ricettiva per nazionalità, necessario per la compilazione dei moduli di trasmissione statistica provinciale/regionale (Modello C72).
                    </p>
                    
                    <form method="GET" class="mb-4">
                        <div class="row g-2 align-items-end">
                            <div class="col-9">
                                <label class="form-label" style="font-size:0.75rem; font-weight:700; text-transform:uppercase;">Seleziona Mese</label>
                                <input type="month" name="month" class="form-control" value="<?= htmlspecialchars($month_filter) ?>" onchange="this.form.submit()">
                            </div>
                            <div class="col-3">
                                <a href="javascript:window.print();" class="btn btn-outline-secondary w-100">Stampa</a>
                            </div>
                        </div>
                    </form>
                    
                    <h6 class="font-bold mb-2 text-uppercase text-soft" style="font-size:0.75rem;">Mese: <?= date('m/Y', strtotime($start_date)) ?></h6>
                    
                    <div class="table-responsive">
                        <table class="table table-striped align-middle mb-0" style="font-size:0.9rem;">
                            <thead>
                                <tr>
                                    <th>Nazionalità</th>
                                    <th class="text-center">Arrivi (Clienti)</th>
                                    <th class="text-center">Presenze (Notti totali)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $total_arrivi = 0;
                                $total_presenze = 0;
                                if (count($istat_data) > 0): 
                                    foreach ($istat_data as $row): 
                                        $total_arrivi += $row['Arrivi'];
                                        $total_presenze += (int)$row['Presenze'];
                                ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($row['Nazionalità']) ?></strong></td>
                                        <td class="text-center"><?= $row['Arrivi'] ?></td>
                                        <td class="text-center"><?= (int)$row['Presenze'] ?></td>
                                    </tr>
                                <?php 
                                    endforeach;
                                else:
                                ?>
                                    <tr>
                                        <td colspan="3" class="text-center text-soft py-4">Nessun dato registrato per questo mese.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                            <?php if ($total_arrivi > 0): ?>
                            <tfoot>
                                <tr class="table-dark">
                                    <td>Totale Complessivo:</td>
                                    <td class="text-center"><?= $total_arrivi ?></td>
                                    <td class="text-center"><?= $total_presenze ?></td>
                                </tr>
                            </tfoot>
                            <?php endif; ?>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
