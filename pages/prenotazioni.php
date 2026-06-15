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

// Paginazione
$per_page = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $per_page;

// Filtri
$where = [];
$params = [];
if (!empty($_GET['stato'])) {
    $stato = $_GET['stato'];
    $where[] = "p.Stato = :stato";
    $params[':stato'] = $stato;
}
if (!empty($_GET['canale'])) {
    $canale = $_GET['canale'];
    $where[] = "p.Canale = :canale";
    $params[':canale'] = $canale;
}
if (!empty($_GET['ospite'])) {
    $ospite = $_GET['ospite'];
    $where[] = "(o.Nome LIKE :ospite OR o.Cognome LIKE :ospite)";
    $params[':ospite'] = "%$ospite%";
}

// Query principale con JOIN per prendere dati di Ospite e Camera, e calcolo automatico dei servizi extra
$sql_base = "SELECT p.*, o.Nome AS OspiteNome, o.Cognome AS OspiteCognome, c.NomeNumero AS CameraNome, c.PrezzoBaseNotte,
        (SELECT COALESCE(SUM(dp.PrezzoFinale * dp.Quantità), 0) FROM dettagli_prenotazione dp WHERE dp.ID_Prenotazione = p.ID_Prenotazione) AS ServiziTotale
        FROM prenotazioni p
        JOIN ospiti o ON p.ID_Ospite = o.ID_Ospite
        JOIN camere c ON p.ID_Camera = c.ID_Camere";

$sql = $sql_base;
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

// Se richiesto l'export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $sql .= " ORDER BY p.DataCheckIn DESC";
    $stmt_exp = $conn->prepare($sql);
    $stmt_exp->execute($params);
    $all_res = $stmt_exp->fetchAll(PDO::FETCH_ASSOC);

    // Caricamento impostazioni tassa di soggiorno
    $config_path = dirname(__DIR__) . '/config_impostazioni.json';
    $tassa_imposta = 2.00;
    if (file_exists($config_path)) {
        $settings = json_decode(file_get_contents($config_path), true);
        if (isset($settings['tassa_soggiorno'])) {
            $tassa_imposta = (float)$settings['tassa_soggiorno'];
        }
    }

    ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="elenco_prenotazioni.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'ID Prenotazione',
        'Ospite',
        'Camera',
        'Check-In',
        'Check-Out',
        'Notti',
        'Ospiti',
        'Stato',
        'Canale',
        'Costo Camera (EUR)',
        'Costo Servizi (EUR)',
        'Tassa Soggiorno (EUR)',
        'Totale Conto (EUR)'
    ], ';');

    foreach ($all_res as $row) {
        $checkin = strtotime($row['DataCheckIn']);
        $checkout = strtotime($row['DataCheckOut']);
        $notti = max(1, round(($checkout - $checkin) / 86400));

        $costo_camera = 0;
        for ($day = $checkin; $day < $checkout; $day += 86400) {
            $curr_price = (float)$row['PrezzoBaseNotte'];
            $m = (int)date('m', $day);
            $dow = (int)date('N', $day);
            if (in_array($m, [6, 7, 8, 12])) {
                $curr_price *= 1.20;
            }
            if (in_array($dow, [5, 6])) {
                $curr_price *= 1.15;
            }
            $costo_camera += $curr_price;
        }

        $tassa = 0.0;
        if (!$row['EsenteTassaSoggiorno']) {
            $tassa = $notti * (int)$row['NumeroOspiti'] * $tassa_imposta;
        }

        $servizi = (float)$row['ServiziTotale'];
        $sconto = 0;
        $sconto_valore = (float)$row['ScontoValore'];
        $sconto_tipo = $row['ScontoTipo'];
        if ($sconto_valore > 0) {
            $stay_total = $costo_camera + $servizi;
            if ($sconto_tipo === 'Percentuale') {
                $sconto = $stay_total * ($sconto_valore / 100);
            } else {
                $sconto = $sconto_valore;
            }
            if ($sconto > $stay_total) {
                $sconto = $stay_total;
            }
        }
        $totale = ($costo_camera + $servizi - $sconto) + $tassa;

        fputcsv($out, [
            $row['ID_Prenotazione'],
            $row['OspiteCognome'] . ' ' . $row['OspiteNome'],
            $row['CameraNome'],
            $row['DataCheckIn'],
            $row['DataCheckOut'],
            $notti,
            $row['NumeroOspiti'],
            $row['Stato'],
            $row['Canale'],
            number_format($costo_camera, 2, ',', ''),
            number_format($servizi, 2, ',', ''),
            number_format($tassa, 2, ',', ''),
            number_format($totale, 2, ',', '')
        ], ';');
    }
    fclose($out);
    exit;
}

$sql .= " ORDER BY p.DataCheckIn DESC LIMIT $per_page OFFSET $offset";
$stmt = $conn->prepare($sql);
$stmt->execute($params);
$result = $stmt->fetchAll();

// Conteggio totale
$sql_count = "SELECT COUNT(*) AS total FROM prenotazioni p JOIN ospiti o ON p.ID_Ospite = o.ID_Ospite";
if (!empty($where)) {
    $sql_count .= " WHERE " . implode(" AND ", $where);
}
$stmt_count = $conn->prepare($sql_count);
$stmt_count->execute($params);
$total_rows = $stmt_count->fetch()['total'];
$total_pages = max(1, ceil($total_rows / $per_page));
?>
<!DOCTYPE html>
<html lang="it">

<head>
    <meta charset="UTF-8">
    <title>Gestione Prenotazioni</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.4">
</head>

<body>

    <?php include '../includes/navbar.php'; ?>

    <div class="container main-content p-4">

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-3">
                <h5 class="mb-0">Gestione Prenotazioni</h5>
                <div class="header-btn-grid">
                    <div class="row g-2">
                        <div class="col-6">
                            <a href="../index.php" class="btn btn-edit btn-sm w-100 text-center">Indietro alla Dashboard</a>
                        </div>
                        <div class="col-6">
                            <button class="btn btn-filters btn-sm w-100" type="button" data-bs-toggle="collapse" data-bs-target="#filterCard">
                                &#9881; Filtri
                            </button>
                        </div>
                        <div class="col-6">
                            <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn btn-edit btn-sm w-100 text-center" title="Esporta in Excel / CSV">
                                📥 Esporta CSV
                            </a>
                        </div>
                        <div class="col-6">
                            <a href="inserisci_prenotazione.php" class="btn btn-insert btn-sm w-100 text-center">
                                &#10010; Nuova Prenotazione
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-body">

                <!-- FILTRI -->
                <div class="collapse mb-3" id="filterCard">
                    <div class="card p-3">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Cerca Ospite</label>
                                <input type="text" name="ospite" class="form-control" placeholder="Nome o cognome..." value="<?= htmlspecialchars($_GET['ospite'] ?? '') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Stato</label>
                                <select name="stato" class="form-select">
                                    <option value="">Tutti</option>
                                    <option value="Confermata" <?= (($_GET['stato'] ?? '') === "Confermata") ? 'selected' : '' ?>>Confermata</option>
                                    <option value="Check-In effettuato" <?= (($_GET['stato'] ?? '') === "Check-In effettuato") ? 'selected' : '' ?>>Check-In effettuato</option>
                                    <option value="Check-out effettuato" <?= (($_GET['stato'] ?? '') === "Check-out effettuato") ? 'selected' : '' ?>>Check-out effettuato</option>
                                    <option value="Annullata" <?= (($_GET['stato'] ?? '') === "Annullata") ? 'selected' : '' ?>>Annullata</option>
                                    <option value="No-show" <?= (($_GET['stato'] ?? '') === "No-show") ? 'selected' : '' ?>>No-show</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Canale</label>
                                <select name="canale" class="form-select">
                                    <option value="">Tutti</option>
                                    <option value="Diretto" <?= (($_GET['canale'] ?? '') === "Diretto") ? 'selected' : '' ?>>Diretto</option>
                                    <option value="Booking" <?= (($_GET['canale'] ?? '') === "Booking") ? 'selected' : '' ?>>Booking</option>
                                    <option value="Airbnb" <?= (($_GET['canale'] ?? '') === "Airbnb") ? 'selected' : '' ?>>Airbnb</option>
                                    <option value="Expedia" <?= (($_GET['canale'] ?? '') === "Expedia") ? 'selected' : '' ?>>Expedia</option>
                                    <option value="Altro" <?= (($_GET['canale'] ?? '') === "Altro") ? 'selected' : '' ?>>Altro</option>
                                </select>
                            </div>
                            <div class="col-md-2 d-flex align-items-end gap-2">
                                <button type="submit" class="btn btn-filters flex-fill">Applica</button>
                                <a href="prenotazioni.php" class="btn btn-edit flex-fill text-center d-flex align-items-center justify-content-center">Reset</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- TABELLA -->
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Ospite</th>
                                <th>Camera</th>
                                <th>Check-in</th>
                                <th>Check-out</th>
                                <th>Notti</th>
                                <th>Stato</th>
                                <th>Prezzo Totale</th>
                                 <th class="text-center">Modifica</th>
                                 <th class="text-center">Servizi</th>
                                 <th class="text-center">Cassa</th>
                                 <th class="text-center">Cancella</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($result && count($result) > 0): ?>
                                <?php foreach ($result as $row):
                                    // Calcolo notti
                                    $checkin = strtotime($row['DataCheckIn']);
                                    $checkout = strtotime($row['DataCheckOut']);
                                    $notti = max(1, round(($checkout - $checkin) / 86400));

                                    // Calcolo costi camera con tariffe stagionali/weekend
                                    $costo_camera = 0;
                                    for ($day = $checkin; $day < $checkout; $day += 86400) {
                                        $current_price = $row['PrezzoBaseNotte'];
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
                                    if (!$row['EsenteTassaSoggiorno']) {
                                        $tassa_totale = $notti * $row['NumeroOspiti'] * $tassa_imposta;
                                    }
                                    $costo_servizi = $row['ServiziTotale'];
                                    $sconto = 0;
                                    $sconto_valore = (float)$row['ScontoValore'];
                                    $sconto_tipo = $row['ScontoTipo'];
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
                                    $totale_prenotazione = ($costo_camera + $costo_servizi - $sconto) + $tassa_totale;

                                    // Configurazione intelligente del pulsante Cestino (🗑)
                                    $is_active = in_array($row['Stato'], ['Confermata', 'Check-In effettuato']);
                                    if ($is_active) {
                                        $delete_url = "annulla_prenotazione.php?id=" . urlencode($row['ID_Prenotazione']);
                                        $delete_onclick = "";
                                        $delete_title = "Annulla Prenotazione (Gestione Policy/Penale)";
                                    } else {
                                        $delete_url = "elimina_prenotazione.php?id=" . urlencode($row['ID_Prenotazione']);
                                        $delete_onclick = "return confirm('Sei sicura di voler eliminare definitivamente questa prenotazione? Tutti i pagamenti e i servizi associati verranno cancellati per sempre.');";
                                        $delete_title = "Elimina Definitivamente";
                                    }

                                    // Colore Badge Stato
                                    $badge_class = 'bg-primary';
                                    if ($row['Stato'] === 'Check-In effettuato') $badge_class = 'bg-success';
                                    if ($row['Stato'] === 'Check-out effettuato') $badge_class = 'bg-secondary';
                                    if ($row['Stato'] === 'Annullata') $badge_class = 'bg-danger';
                                    if ($row['Stato'] === 'No-show') $badge_class = 'bg-dark';
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars($row['ID_Prenotazione']) ?></td>
                                        <td class="font-bold">
                                            <?= htmlspecialchars($row['OspiteCognome'] . ' ' . $row['OspiteNome']) ?>
                                        </td>
                                        <td>
                                            <small class="font-semibold text-accent-primary"><?= htmlspecialchars($row['CameraNome']) ?></small>
                                        </td>
                                        <td><?= date('d/m/Y', $checkin) ?></td>
                                        <td><?= date('d/m/Y', $checkout) ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= $notti ?> nott<?= $notti > 1 ? 'i' : 'a' ?></span></td>
                                        <td>
                                            <span class="badge <?= $badge_class ?>" <?php if ($row['Stato'] === 'Annullata' && !empty($row['MotivoCancellazione'])): ?>title="Motivo: <?= htmlspecialchars($row['MotivoCancellazione']) ?><?php if ($row['PenaleCancellazione'] > 0): ?> - Penale: <?= number_format($row['PenaleCancellazione'], 2, ',', '.') ?> €<?php endif; ?>" style="cursor: help;" <?php endif; ?>><?= htmlspecialchars($row['Stato']) ?></span>
                                        </td>
                                        <td class="font-bold" title="Camera: <?= number_format($costo_camera, 2, ',', '.') ?> € + Servizi: <?= number_format($costo_servizi, 2, ',', '.') ?> €<?php if ($sconto > 0): ?> - Sconto: <?= number_format($sconto, 2, ',', '.') ?> €<?php endif; ?>">
                                            <?= number_format($totale_prenotazione, 2, ',', '.') ?> €
                                            <?php if ($sconto > 0): ?>
                                                <small class="text-danger d-block font-semibold" style="font-size:0.7rem;">-<?= number_format($sconto, 2, ',', '.') ?> €</small>
                                            <?php endif; ?>
                                        </td>
                                        <!-- Modifica -->
                                        <td class="text-center">
                                            <a href="modifica_prenotazione.php?id=<?= urlencode($row['ID_Prenotazione']) ?>" class="btn btn-edit btn-sm btn-action-square" title="Modifica">
                                                ✎
                                            </a>
                                        </td>
                                        <!-- Gestisci Servizi Extra -->
                                        <td class="text-center">
                                            <a href="servizi_prenotazione.php?id=<?= $row['ID_Prenotazione'] ?>" class="btn btn-edit btn-sm btn-action-square" title="Gestisci Servizi Aggiuntivi">
                                                🍔
                                            </a>
                                        </td>
                                        <!-- Gestisci Cassa/Pagamenti -->
                                        <td class="text-center">
                                            <a href="pagamenti_prenotazione.php?id=<?= $row['ID_Prenotazione'] ?>" class="btn btn-edit btn-sm btn-action-square" title="Gestisci Pagamenti">
                                                💳
                                            </a>
                                        </td>
                                        <!-- Elimina / Annulla (Smart Trash) -->
                                        <td class="text-center">
                                            <a href="<?= $delete_url ?>" class="btn btn-delete btn-sm btn-action-square" title="<?= $delete_title ?>" <?php if (!empty($delete_onclick)): ?>onclick="<?= $delete_onclick ?>" <?php endif; ?>>
                                                🗑
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="12" class="text-center">Nessuna prenotazione registrata</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- PAGINAZIONE -->
                <nav>
                    <ul class="pagination justify-content-center mt-3">
                        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">«</a>
                        </li>
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                                <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">»</a>
                        </li>
                    </ul>
                </nav>

            </div>
        </div>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>