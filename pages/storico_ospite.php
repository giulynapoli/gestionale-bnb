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
    die("ID ospite mancante.");
}
$id_ospite = (int)$_GET['id'];

// Recupero dati ospite
$stmt_ospite = $conn->prepare("SELECT * FROM ospiti WHERE ID_Ospite = ?");
$stmt_ospite->execute([$id_ospite]);
$ospite = $stmt_ospite->fetch();
if (!$ospite) {
    die("Ospite non trovato.");
}

// Recupero prenotazioni dell'ospite
$stmt_prenotazioni = $conn->prepare("
    SELECT p.*, c.NomeNumero AS CameraNome, c.PrezzoBaseNotte,
           (SELECT COALESCE(SUM(dp.PrezzoFinale * dp.Quantità), 0) 
            FROM dettagli_prenotazione dp 
            WHERE dp.ID_Prenotazione = p.ID_Prenotazione) AS ServiziTotale,
           (SELECT COALESCE(SUM(CASE WHEN cp.Tipo = 'Rimborso' THEN -cp.Importo ELSE cp.Importo END), 0) 
            FROM `cassa/pagamenti` cp 
            WHERE cp.ID_Prenotazione = p.ID_Prenotazione) AS PagatoTotale
    FROM prenotazioni p
    JOIN camere c ON p.ID_Camera = c.ID_Camere
    WHERE p.ID_Ospite = ?
    ORDER BY p.DataCheckIn DESC
");
$stmt_prenotazioni->execute([$id_ospite]);
$prenotazioni = $stmt_prenotazioni->fetchAll();

// Recupero servizi addebitati per raggrupparli per prenotazione
$stmt_servizi = $conn->prepare("
    SELECT dp.*, se.NomeServizio, se.UnitàMisura, dp.ID_Prenotazione
    FROM dettagli_prenotazione dp
    JOIN servizi_extra se ON dp.ID_Servizio = se.ID_Servizio
    JOIN prenotazioni p ON dp.ID_Prenotazione = p.ID_Prenotazione
    WHERE p.ID_Ospite = ?
");
$stmt_servizi->execute([$id_ospite]);
$servizi_res = $stmt_servizi->fetchAll();

$servizi_by_pren = [];
foreach ($servizi_res as $s) {
    $servizi_by_pren[$s['ID_Prenotazione']][] = $s;
}

// Calcolo Statistiche Complessive dell'Ospite
$totalePrenotazioni = count($prenotazioni);
$totaleNotti = 0;
$totaleSpeso = 0;

// Caricamento impostazioni tassa di soggiorno
$config_path = dirname(__DIR__) . '/config_impostazioni.json';
$tassa_imposta = 2.00;
if (file_exists($config_path)) {
    $settings = json_decode(file_get_contents($config_path), true);
    if (isset($settings['tassa_soggiorno'])) {
        $tassa_imposta = (float)$settings['tassa_soggiorno'];
    }
}

foreach ($prenotazioni as $p) {
    if ($p['Stato'] !== 'Annullata') {
        $checkin = strtotime($p['DataCheckIn']);
        $checkout = strtotime($p['DataCheckOut']);
        $notti = max(1, round(($checkout - $checkin) / 86400));
        $totaleNotti += $notti;
        
        // Calcolo tariffe stagionali/weekend dinamiche
        $costo_soggiorno = 0;
        for ($day = $checkin; $day < $checkout; $day += 86400) {
            $current_price = $p['PrezzoBaseNotte'];
            $month = (int)date('m', $day);
            $dayOfWeek = (int)date('N', $day); // 1 = lunedì, 7 = domenica
            
            // Maggiorazione Stagionale (+20% in Giugno, Luglio, Agosto, Dicembre)
            if (in_array($month, [6, 7, 8, 12])) {
                $current_price *= 1.20;
            }
            // Maggiorazione Weekend (+15% Venerdì e Sabato notte)
            if (in_array($dayOfWeek, [5, 6])) {
                $current_price *= 1.15;
            }
            $costo_soggiorno += $current_price;
        }
        
        // Tassa soggiorno
        $costo_tassa = 0;
        if (!$p['EsenteTassaSoggiorno']) {
            $costo_tassa = $notti * $p['NumeroOspiti'] * $tassa_imposta;
        }
        
        $totale_conto = $costo_soggiorno + $p['ServiziTotale'] + $costo_tassa;
        $totaleSpeso += $totale_conto;
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Storico Ospite - <?= htmlspecialchars($ospite['Cognome'] . ' ' . $ospite['Nome']) ?></title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <!-- Intestazione e pulsante indietro -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-1 font-bold text-accent-primary">Scheda Storica Ospite</h2>
            <p class="text-soft mb-0">Visualizzazione del profilo completo e delle prenotazioni effettuate.</p>
        </div>
        <a href="ospiti.php" class="btn btn-edit">&larr; Torna a Ospiti</a>
    </div>

    <div class="row g-4">
        <!-- Scheda Anagrafica Ospite -->
        <div class="col-md-4">
            <div class="card p-4 h-100">
                <div class="text-center mb-3">
                    <div class="d-inline-flex align-items-center justify-content-center bg-accent-soft text-accent-primary mb-3" style="width: 70px; height: 70px; border-radius: 50%; font-size: 2rem; font-weight:700;">
                        👤
                    </div>
                    <h4 class="font-bold mb-1"><?= htmlspecialchars($ospite['Cognome'] . ' ' . $ospite['Nome']) ?></h4>
                    <span class="badge bg-light text-dark border">ID Ospite: #<?= $ospite['ID_Ospite'] ?></span>
                </div>
                
                <hr class="my-3">
                
                <div class="d-flex flex-column gap-2" style="font-size:0.9rem;">
                    <div>
                        <strong class="text-soft text-uppercase d-block" style="font-size:0.7rem;">Documento</strong>
                        <span><?= htmlspecialchars($ospite['TipoDocumento']) ?> - <?= htmlspecialchars($ospite['NumeroDocumento']) ?></span>
                    </div>
                    <div>
                        <strong class="text-soft text-uppercase d-block" style="font-size:0.7rem;">Nazionalità</strong>
                        <span><?= htmlspecialchars($ospite['Nazionalità']) ?></span>
                    </div>
                    <div>
                        <strong class="text-soft text-uppercase d-block" style="font-size:0.7rem;">Telefono</strong>
                        <span><?= htmlspecialchars($ospite['Telefono'] ?? 'Non indicato') ?></span>
                    </div>
                    <div>
                        <strong class="text-soft text-uppercase d-block" style="font-size:0.7rem;">Email</strong>
                        <span class="text-truncate-custom d-block"><?= htmlspecialchars($ospite['Email'] ?? 'Non indicata') ?></span>
                    </div>
                    <div>
                        <strong class="text-soft text-uppercase d-block" style="font-size:0.7rem;">Data di Nascita</strong>
                        <span><?= $ospite['DataNascita'] ? date('d/m/Y', strtotime($ospite['DataNascita'])) : 'Non indicata' ?></span>
                    </div>
                    <div>
                        <strong class="text-soft text-uppercase d-block" style="font-size:0.7rem;">Indirizzo</strong>
                        <span><?= htmlspecialchars($ospite['Indirizzo'] ?? 'Non indicato') ?></span>
                    </div>
                    <div>
                        <strong class="text-soft text-uppercase d-block" style="font-size:0.7rem;">Data Registrazione</strong>
                        <span><?= date('d/m/Y H:i', strtotime($ospite['DataRegistrazione'])) ?></span>
                    </div>
                </div>

                <?php if (!empty($ospite['Note'])): ?>
                    <div class="mt-4 p-3 bg-light rounded-3 border-start border-4 border-warning">
                        <strong class="d-block mb-1 text-warning" style="font-size:0.75rem; font-weight:700; text-uppercase:true;">Note e Preferenze:</strong>
                        <p class="mb-0 text-dark" style="font-size:0.85rem; font-style:italic;">"<?= htmlspecialchars($ospite['Note']) ?>"</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Statistiche e Elenco Prenotazioni -->
        <div class="col-md-8">
            <div class="d-flex flex-column gap-4">
                
                <!-- Statistiche veloci -->
                <div class="row g-3">
                    <div class="col-4">
                        <div class="card p-3 text-center">
                            <h6 class="text-soft mb-1" style="font-size:0.75rem; text-uppercase:true;">Soggiorni</h6>
                            <p class="mb-0 font-bold text-accent-primary" style="font-size:1.6rem;"><?= $totalePrenotazioni ?></p>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="card p-3 text-center">
                            <h6 class="text-soft mb-1" style="font-size:0.75rem; text-uppercase:true;">Notti Soggiornate</h6>
                            <p class="mb-0 font-bold" style="font-size:1.6rem; color: var(--text-main);"><?= $totaleNotti ?></p>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="card p-3 text-center">
                            <h6 class="text-soft mb-1" style="font-size:0.75rem; text-uppercase:true;">Totale Speso</h6>
                            <p class="mb-0 font-bold text-success" style="font-size:1.6rem;"><?= number_format($totaleSpeso, 2, ',', '.') ?> €</p>
                        </div>
                    </div>
                </div>

                <!-- Tabella delle prenotazioni -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Storico Prenotazioni dell'Ospite</h5>
                    </div>
                    <div class="card-body">
                        <?php if (count($prenotazioni) > 0): ?>
                            <div class="table-responsive">
                                <table class="table align-middle">
                                    <thead>
                                        <tr>
                                            <th>Stato / Date</th>
                                            <th>Camera</th>
                                            <th>Ospiti</th>
                                            <th>Servizi Aggiunti</th>
                                            <th>Conto Totale</th>
                                            <th>Stato Pagamenti</th>
                                            <th class="actions">Azioni</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($prenotazioni as $p): 
                                            $checkin = strtotime($p['DataCheckIn']);
                                            $checkout = strtotime($p['DataCheckOut']);
                                            $notti = max(1, round(($checkout - $checkin) / 86400));
                                            
                                            // Ricalcolo del conto per questa prenotazione
                                            $costo_camera = 0;
                                            $breakdown_price = [];
                                            for ($day = $checkin; $day < $checkout; $day += 86400) {
                                                $current_price = $p['PrezzoBaseNotte'];
                                                $month = (int)date('m', $day);
                                                $dayOfWeek = (int)date('N', $day);
                                                
                                                if (in_array($month, [6, 7, 8, 12])) {
                                                    $current_price *= 1.20;
                                                }
                                                if (in_array($dayOfWeek, [5, 6])) {
                                                    $current_price *= 1.15;
                                                }
                                                $costo_camera += $current_price;
                                            }
                                            
                                            $costo_tassa = 0;
                                            if (!$p['EsenteTassaSoggiorno']) {
                                                $costo_tassa = $notti * $p['NumeroOspiti'] * $tassa_imposta;
                                            }
                                            
                                            $totale_conto = $costo_camera + $p['ServiziTotale'] + $costo_tassa;
                                            $differenza = $totale_conto - $p['PagatoTotale'];
                                            
                                            // Badge dello stato
                                            $badge_class = 'bg-primary';
                                            if ($p['Stato'] === 'Check-In effettuato') $badge_class = 'bg-success';
                                            if ($p['Stato'] === 'Check-out effettuato') $badge_class = 'bg-secondary';
                                            if ($p['Stato'] === 'Annullata') $badge_class = 'bg-danger';
                                            if ($p['Stato'] === 'No-show') $badge_class = 'bg-dark';
                                        ?>
                                            <tr>
                                                <td>
                                                    <span class="badge <?= $badge_class ?> mb-1"><?= htmlspecialchars($p['Stato']) ?></span>
                                                    <br><small class="font-semibold text-dark"><?= date('d/m/Y', $checkin) ?> ➔ <?= date('d/m/Y', $checkout) ?></small>
                                                    <br><small class="text-soft"><?= $notti ?> nott<?= $notti > 1 ? 'i' : 'a' ?></small>
                                                </td>
                                                <td>
                                                    <small class="font-bold text-accent-primary d-block"><?= htmlspecialchars($p['CameraNome']) ?></small>
                                                    <small class="text-soft">Canale: <?= htmlspecialchars($p['Canale']) ?></small>
                                                </td>
                                                <td class="text-center font-semibold"><?= htmlspecialchars($p['NumeroOspiti']) ?></td>
                                                <td>
                                                    <?php 
                                                    $id_p = $p['ID_Prenotazione'];
                                                    if (isset($servizi_by_pren[$id_p]) && count($servizi_by_pren[$id_p]) > 0): 
                                                        foreach ($servizi_by_pren[$id_p] as $s):
                                                    ?>
                                                        <span class="badge bg-light text-dark border mb-1" style="font-size:0.75rem;">
                                                            <?= htmlspecialchars($s['NomeServizio']) ?> (×<?= $s['Quantità'] ?>)
                                                        </span><br>
                                                    <?php 
                                                        endforeach;
                                                    else:
                                                    ?>
                                                        <small class="text-soft">- Nessuno -</small>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="font-bold">
                                                    <?= number_format($totale_conto, 2, ',', '.') ?> €
                                                    <?php if ($costo_tassa > 0): ?>
                                                        <br><small class="text-soft" style="font-size:0.7rem; font-weight:normal;">Tassa: <?= number_format($costo_tassa, 2, ',', '.') ?> € incl.</small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($p['Stato'] === 'Annullata'): ?>
                                                        <span class="text-soft font-semibold">Annullata</span>
                                                    <?php elseif (abs($differenza) < 0.01): ?>
                                                        <span class="badge bg-success-soft text-success">✓ Saldata</span>
                                                    <?php elseif ($differenza > 0): ?>
                                                        <span class="badge bg-danger-soft text-danger">Mancano <?= number_format($differenza, 2, ',', '.') ?> €</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-info-soft text-primary">Credito <?= number_format(abs($differenza), 2, ',', '.') ?> €</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="actions">
                                                    <div class="d-flex gap-1">
                                                        <a href="modifica_prenotazione.php?id=<?= $p['ID_Prenotazione'] ?>" class="btn btn-edit btn-sm" title="Modifica Prenotazione">
                                                            ✎
                                                        </a>
                                                        <a href="pagamenti_prenotazione.php?id=<?= $p['ID_Prenotazione'] ?>" class="btn btn-edit btn-sm px-2" title="Gestisci Cassa">
                                                            💳
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-soft text-center mb-0 py-3">Questo ospite non ha ancora effettuato prenotazioni.</p>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
