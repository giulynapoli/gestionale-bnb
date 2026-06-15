<?php
include 'config.php';
session_start();
if (!isset($_SESSION['logged_in'])) {
    header("Location: login.php");
    exit;
}

// 1. Calcoli Statistiche e KPI in tempo reale (CURDATE() / oggi)
$resOspiti = $conn->query("SELECT COUNT(*) AS total FROM ospiti");
$rowOspiti = $resOspiti->fetch();
$totaleOspiti = $rowOspiti['total'];

$resCamere = $conn->query("SELECT COUNT(*) AS total FROM camere");
$rowCamere = $resCamere->fetch();
$camereTotale = $rowCamere['total'];

// Camere occupate OGGI
$sqlOccupate = "
    SELECT COUNT(DISTINCT ID_Camera) AS total
    FROM prenotazioni 
    WHERE Stato IN ('Confermata', 'Check-In effettuato') 
      AND DataCheckIn <= CURDATE() 
      AND DataCheckOut > CURDATE()
";
$resOccupate = $conn->query($sqlOccupate);
$rowOccupate = $resOccupate->fetch();
$camereOccupateOggi = $rowOccupate['total'];

$tassoOccupazione = ($camereTotale > 0) ? round(($camereOccupateOggi / $camereTotale) * 100) : 0;
$camereDisponibili = $camereTotale - $camereOccupateOggi;
if ($camereDisponibili < 0) {
    $camereDisponibili = 0;
}

// Camere da pulire
$resPulire = $conn->query("SELECT COUNT(*) AS total FROM camere WHERE StatoPulizia = 'Da pulire'");
$rowPulire = $resPulire->fetch();
$camereDaPulire = $rowPulire['total'];

// Incassi odierni (Cassa/Pagamenti)
$sqlIncasso = "
    SELECT COALESCE(SUM(CASE WHEN Tipo = 'Rimborso' THEN -Importo ELSE Importo END), 0) AS total
    FROM `cassa/pagamenti` 
    WHERE DATE(DataOraPagamento) = CURDATE()
";
$resIncasso = $conn->query($sqlIncasso);
$rowIncasso = $resIncasso->fetch();
$incassoOggi = $rowIncasso['total'];

// Arrivi di oggi (Check-in previsti)
$arriviOggi = $conn->query("
    SELECT p.*, o.Nome, o.Cognome, c.NomeNumero AS CameraNome
    FROM prenotazioni p
    JOIN ospiti o ON p.ID_Ospite = o.ID_Ospite
    JOIN camere c ON p.ID_Camera = c.ID_Camere
    WHERE p.DataCheckIn = CURDATE() AND p.Stato != 'Annullata'
")->fetchAll();

// Partenze di oggi (Check-out previsti)
$partenzeOggi = $conn->query("
    SELECT p.*, o.Nome, o.Cognome, c.NomeNumero AS CameraNome
    FROM prenotazioni p
    JOIN ospiti o ON p.ID_Ospite = o.ID_Ospite
    JOIN camere c ON p.ID_Camera = c.ID_Camere
    WHERE p.DataCheckOut = CURDATE() AND p.Stato != 'Annullata'
")->fetchAll();

// Catalogo camere con stato pulizia
$camereStato = $conn->query("SELECT ID_Camere, NomeNumero, StatoPulizia, Tipologia FROM camere ORDER BY NomeNumero ASC LIMIT 6")->fetchAll();

// Ultimi 5 ospiti registrati
$queryUltimi = "SELECT * FROM ospiti ORDER BY ID_Ospite DESC LIMIT 5";
$resultUltimi = $conn->query($queryUltimi)->fetchAll();

// Calcolo andamento ultimi 7 giorni
$andamento = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $d_lbl = date('d/m', strtotime($d));
    
    $stmt_c = $conn->prepare("
        SELECT COUNT(DISTINCT ID_Camera) AS total
        FROM prenotazioni 
        WHERE Stato IN ('Confermata', 'Check-In effettuato', 'Check-out effettuato') 
          AND DataCheckIn <= :d 
          AND DataCheckOut > :d
    ");
    $stmt_c->execute([':d' => $d]);
    $row_c = $stmt_c->fetch();
    $occ = (int)$row_c['total'];
    
    $stmt_p = $conn->prepare("
        SELECT COALESCE(SUM(CASE WHEN Tipo = 'Rimborso' THEN -Importo ELSE Importo END), 0) AS total
        FROM `cassa/pagamenti`
        WHERE DATE(DataOraPagamento) = :d
    ");
    $stmt_p->execute([':d' => $d]);
    $row_p = $stmt_p->fetch();
    $inc = (float)$row_p['total'];
    
    $andamento[] = [
        'giorno' => $d_lbl,
        'occupazione' => $occ,
        'incasso' => $inc
    ];
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - Gestionale BnB</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
</head>
<body>

<?php include 'includes/navbar.php'; ?>

<!-- CONTENUTO PRINCIPALE -->
<div class="container main-content p-4">

    <?php if (isset($_GET['error']) && $_GET['error'] === 'accesso_negato'): ?>
        <div class="alert alert-danger alert-dismissible fade show font-semibold mb-4" role="alert" style="border-radius: 12px; box-shadow: var(--shadow-sm);">
            <strong>✗ Accesso Negato:</strong> Non disponi dei permessi necessari per visualizzare la pagina richiesta.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- BENVENUTA CARD -->
    <div class="card mb-4">
        <div class="card-body d-flex justify-content-between align-items-center p-4">
            <div>
                <h3 class="mb-1 font-bold text-accent-primary">Benvenuta nella tua Dashboard</h3>
                <p class="text-soft mb-0">Riepilogo delle attività, dello stato di occupazione e delle pulizie del B&B ad oggi (<?= date('d-m-Y') ?>).</p>
            </div>
            <?php if ($_SESSION['ruolo'] !== 'Housekeeping'): ?>
            <a href="/pages/inserisci_prenotazione.php" class="btn btn-insert d-none d-md-block">
                + Nuova Prenotazione
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- RIGA DELLE STATISTICHE / KPI -->
    <div class="row g-3 mb-4">

        <?php 
        $col_size = ($_SESSION['ruolo'] === 'Manager') ? 'col-12 col-md-6 col-lg-3' : (($_SESSION['ruolo'] === 'Receptionist') ? 'col-12 col-md-4' : 'col-12 col-md-6');
        ?>

        <!-- Tasso Occupazione -->
        <div class="<?= $col_size ?>">
            <div class="card card-interactive p-4 d-flex flex-row justify-content-between align-items-center h-100">
                <div>
                    <h6 class="text-soft mb-2 text-uppercase" style="font-size: 0.75rem; font-weight: 700; letter-spacing: 0.5px;">Occupazione Oggi</h6>
                    <p class="display-6 mb-1" style="font-size: 2rem; font-weight: 700; color: var(--text-main);"><?= $tassoOccupazione ?>%</p>
                    <small class="text-soft"><?= $camereOccupateOggi ?> su <?= $camereTotale ?> camere occ.</small>
                </div>
                <div class="icon-shape d-flex align-items-center justify-content-center" style="width: 52px; height: 52px; border-radius: 12px; background-color: var(--accent-soft); color: var(--accent-primary);">
                    <!-- Icona Letto/Occupazione -->
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4v16M2 8h20M2 17h20M22 4v16M16 8v9M6 8v9"/></svg>
                </div>
            </div>
        </div>

        <?php if ($_SESSION['ruolo'] === 'Manager'): ?>
        <!-- Incasso Giornaliero -->
        <div class="col-12 col-md-6 col-lg-3">
            <div class="card card-interactive p-4 d-flex flex-row justify-content-between align-items-center h-100">
                <div>
                    <h6 class="text-soft mb-2 text-uppercase" style="font-size: 0.75rem; font-weight: 700; letter-spacing: 0.5px;">Incasso Odierno</h6>
                    <p class="display-6 mb-1" style="font-size: 2rem; font-weight: 700; color: var(--success);"><?= number_format($incassoOggi, 2, ',', '.') ?> €</p>
                    <small class="text-soft">Transazioni odierne</small>
                </div>
                <div class="icon-shape d-flex align-items-center justify-content-center" style="width: 52px; height: 52px; border-radius: 12px; background-color: #ecfdf5; color: var(--success);">
                    <!-- Icona Banconote -->
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/></svg>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($_SESSION['ruolo'] !== 'Housekeeping'): ?>
        <!-- Arrivi / Partenze -->
        <div class="<?= $col_size ?>">
            <a href="/pages/prenotazioni.php" class="text-decoration-none h-100 d-block w-100">
                <div class="card card-interactive p-4 d-flex flex-row justify-content-between align-items-center h-100">
                    <div>
                        <h6 class="text-soft mb-2 text-uppercase" style="font-size: 0.75rem; font-weight: 700; letter-spacing: 0.5px;">Movimenti Oggi</h6>
                        <p class="display-6 mb-1" style="font-size: 2rem; font-weight: 700; color: var(--text-main);">
                            <?= count($arriviOggi) ?> In / <?= count($partenzeOggi) ?> Out
                        </p>
                        <small class="text-soft">Check-in / Check-out</small>
                    </div>
                    <div class="icon-shape d-flex align-items-center justify-content-center" style="width: 52px; height: 52px; border-radius: 12px; background-color: var(--bg-card-soft); color: var(--text-soft);">
                        <!-- Icona Frecce Scambio -->
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>
                    </div>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <!-- Camere da Pulire -->
        <div class="<?= $col_size ?>">
            <a href="/pages/camere.php" class="text-decoration-none h-100 d-block w-100">
                <div class="card card-interactive p-4 d-flex flex-row justify-content-between align-items-center h-100">
                    <div>
                        <h6 class="text-soft mb-2 text-uppercase" style="font-size: 0.75rem; font-weight: 700; letter-spacing: 0.5px;">Pulizie Camere</h6>
                        <p class="display-6 mb-1" style="font-size: 2rem; font-weight: 700; color: <?= $camereDaPulire > 0 ? 'var(--danger)' : 'var(--success)' ?>;">
                            <?= $camereDaPulire ?>
                        </p>
                        <small class="text-soft">Camere "Da pulire"</small>
                    </div>
                    <div class="icon-shape d-flex align-items-center justify-content-center" style="width: 52px; height: 52px; border-radius: 12px; background-color: #fffbeb; color: #d97706;">
                        <!-- Icona Scopa/Pulizia -->
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M5 12h14M19 12l-4 4M5 12l4-4"/></svg>
                    </div>
                </div>
            </a>
        </div>

    </div>

    <?php if ($_SESSION['ruolo'] === 'Manager'): ?>
    <!-- SEZIONE STATISTICHE E ANDAMENTO (TABELLA SEMPLICE) -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Andamento dell'Attività (Ultimi 7 Giorni)</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped align-middle text-center mb-0">
                    <thead>
                        <tr>
                            <th>Giorno</th>
                            <th>Camere Occupate</th>
                            <th>Tasso Occupazione</th>
                            <th>Incasso del Giorno</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($andamento as $a_data): 
                            $tasso = ($camereTotale > 0) ? round(($a_data['occupazione'] / $camereTotale) * 100) : 0;
                        ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($a_data['giorno']) ?></strong></td>
                                <td><?= htmlspecialchars($a_data['occupazione']) ?> / <?= $camereTotale ?> camere</td>
                                <td>
                                    <span class="badge bg-secondary"><?= $tasso ?>%</span>
                                </td>
                                <td class="font-bold text-success"><?= number_format($a_data['incasso'], 2, ',', '.') ?> €</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- SEZIONE OPERATIVA DI OGGI -->
    <div class="row g-4 mb-4">
        
        <?php if ($_SESSION['ruolo'] !== 'Housekeeping'): ?>
        <!-- COLONNA ARRIVI E PARTENZE DI OGGI -->
        <div class="col-md-7">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Check-in / Check-out Odierni</h5>
                </div>
                <div class="card-body">
                    
                    <h6 class="text-soft mb-3 text-uppercase" style="font-size:0.75rem; font-weight:700;">Arrivi previsti (Check-in)</h6>
                    <?php if (count($arriviOggi) > 0): ?>
                        <div class="list-group mb-4">
                            <?php foreach ($arriviOggi as $a): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-3 border-bottom">
                                    <div>
                                        <div class="font-bold"><?= htmlspecialchars($a['Cognome'] . ' ' . $a['Nome']) ?></div>
                                        <small class="text-soft">Stanza: <span class="text-accent-primary font-semibold"><?= htmlspecialchars($a['CameraNome']) ?></span> • Canale: <?= htmlspecialchars($a['Canale']) ?></small>
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-primary"><?= htmlspecialchars($a['Stato']) ?></span>
                                        <a href="/pages/modifica_prenotazione.php?id=<?= $a['ID_Prenotazione'] ?>" class="btn btn-edit btn-sm px-2">Gestisci</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-soft mb-4" style="font-size:0.9rem;">Nessun arrivo previsto per oggi.</p>
                    <?php endif; ?>

                    <h6 class="text-soft mb-3 text-uppercase" style="font-size:0.75rem; font-weight:700;">Partenze previste (Check-out)</h6>
                    <?php if (count($partenzeOggi) > 0): ?>
                        <div class="list-group">
                            <?php foreach ($partenzeOggi as $p): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-3 border-bottom">
                                    <div>
                                        <div class="font-bold"><?= htmlspecialchars($p['Cognome'] . ' ' . $p['Nome']) ?></div>
                                        <small class="text-soft">Stanza: <span class="text-accent-primary font-semibold"><?= htmlspecialchars($p['CameraNome']) ?></span> • Stato: <?= htmlspecialchars($p['Stato']) ?></small>
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-secondary"><?= htmlspecialchars($p['Stato']) ?></span>
                                        <a href="/pages/pagamenti_prenotazione.php?id=<?= $p['ID_Prenotazione'] ?>" class="btn btn-edit btn-sm px-2">Cassa</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-soft mb-0" style="font-size:0.9rem;">Nessuna partenza prevista per oggi.</p>
                    <?php endif; ?>

                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- COLONNA STATO PULIZIA RAPIDO -->
        <div class="<?= ($_SESSION['ruolo'] === 'Housekeeping') ? 'col-12' : 'col-md-5' ?>">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Stato Pulizia Camere</h5>
                    <a href="/pages/camere.php" class="text-decoration-none text-accent-primary" style="font-size:0.85rem; font-weight:600;">Gestisci tutte</a>
                </div>
                <div class="card-body">
                    <?php if ($camereStato && count($camereStato) > 0): ?>
                        <div class="list-group">
                            <?php foreach ($camereStato as $c): 
                                $badge_col = 'bg-success';
                                if ($c['StatoPulizia'] === 'Da pulire') $badge_col = 'bg-warning text-dark';
                                if ($c['StatoPulizia'] === 'In manutenzione') $badge_col = 'bg-danger';
                            ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-2 border-bottom">
                                    <div>
                                        <span class="font-semibold text-accent-primary"><?= htmlspecialchars($c['NomeNumero']) ?></span>
                                        <br><small class="text-soft"><?= htmlspecialchars($c['Tipologia']) ?></small>
                                    </div>
                                    <span class="badge <?= $badge_col ?>"><?= htmlspecialchars($c['StatoPulizia']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-soft text-center mb-0">Nessuna camera inserita.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>

    <?php if ($_SESSION['ruolo'] !== 'Housekeeping'): ?>
    <!-- SEZIONE ULTIMI OSPITI REGISTRATI -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Ultimi Ospiti Registrati</h5>
            <a href="/pages/ospiti.php" class="text-decoration-none text-accent-primary" style="font-size:0.85rem; font-weight:600;">Vedi tutti gli Ospiti</a>
        </div>
        <div class="card-body">
            <?php if (count($resultUltimi) > 0): ?>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nome e Cognome</th>
                                <th>Nazionalità</th>
                                <th>Telefono</th>
                                <th>Email</th>
                                <th>Data Registrazione</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($resultUltimi as $row): ?>
                            <tr>
                                <td><?= $row['ID_Ospite'] ?></td>
                                <td class="font-semibold"><?= htmlspecialchars($row['Cognome'] . ' ' . $row['Nome']) ?></td>
                                <td><?= htmlspecialchars($row['Nazionalità']) ?></td>
                                <td><?= htmlspecialchars($row['Telefono']) ?></td>
                                <td class="text-soft"><?= htmlspecialchars($row['Email']) ?></td>
                                <td class="text-soft"><?= date('d/m/Y H:i', strtotime($row['DataRegistrazione'])) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="mb-0 text-soft">Non ci sono ancora ospiti registrati.</p>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
