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

// Intervallo di giorni da visualizzare (7, 14, 30)
$range = isset($_GET['range']) ? (int)$_GET['range'] : 14;
if (!in_array($range, [7, 14, 30])) {
    $range = 14;
}

// Data di partenza del planner (default: oggi)
$start_date_str = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d');
$start_timestamp = strtotime($start_date_str);

// Calcoliamo i giorni da visualizzare in base al range
$days = [];
for ($i = 0; $i < $range; $i++) {
    $date = date('Y-m-d', strtotime("+$i day", $start_timestamp));
    $days[] = [
        'date' => $date,
        'day_num' => date('d', strtotime($date)),
        'day_name' => date('D', strtotime($date)),
        'month' => date('m', strtotime($date))
    ];
}

$end_date_str = end($days)['date'];

// Traduzione dei giorni della settimana in Italiano
$dizionario_giorni = [
    'Mon' => 'Lun', 'Tue' => 'Mar', 'Wed' => 'Mer', 'Thu' => 'Gio',
    'Fri' => 'Ven', 'Sat' => 'Sab', 'Sun' => 'Dom'
];

// Filtri Camere
$where_rooms = [];
$params_rooms = [];
$filtro_tipologia = isset($_GET['tipologia']) ? $_GET['tipologia'] : '';
$filtro_stato = isset($_GET['stato_pulizia']) ? $_GET['stato_pulizia'] : '';

if (!empty($filtro_tipologia)) {
    $where_rooms[] = "Tipologia = :tipologia";
    $params_rooms[':tipologia'] = $filtro_tipologia;
}
if (!empty($filtro_stato)) {
    $where_rooms[] = "StatoPulizia = :stato";
    $params_rooms[':stato'] = $filtro_stato;
}

$sql_rooms = "SELECT * FROM camere";
if (!empty($where_rooms)) {
    $sql_rooms .= " WHERE " . implode(" AND ", $where_rooms);
}
$sql_rooms .= " ORDER BY NomeNumero ASC";

$stmt_rooms = $conn->prepare($sql_rooms);
$stmt_rooms->execute($params_rooms);
$rooms = $stmt_rooms->fetchAll();

// Carichiamo le prenotazioni che si sovrappongono all'intervallo di 14 giorni con PDO
$query_pren = "
    SELECT p.*, o.Nome, o.Cognome 
    FROM prenotazioni p
    JOIN ospiti o ON p.ID_Ospite = o.ID_Ospite
    WHERE p.Stato != 'Annullata'
      AND p.DataCheckIn <= ?
      AND p.DataCheckOut >= ?
";
$stmt_pren = $conn->prepare($query_pren);
$stmt_pren->execute([$end_date_str, $start_date_str]);
$pren_res = $stmt_pren->fetchAll();

$bookings_by_room = [];
foreach ($pren_res as $b) {
    $bookings_by_room[$b['ID_Camera']][] = $b;
}

// Funzioni di navigazione date
$prev_week = date('Y-m-d', strtotime('-7 day', $start_timestamp));
$next_week = date('Y-m-d', strtotime('+7 day', $start_timestamp));
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Planner Prenotazioni - Tape Chart</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
    <style>
        .planner-table th, .planner-table td {
            text-align: center;
            border: 1px solid var(--border-soft);
            padding: 8px;
            height: 60px;
            vertical-align: middle;
        }
        .planner-table th {
            background: #fafafb;
            font-size: 0.75rem;
            font-weight: 700;
            min-width: 45px;
        }
        .planner-room-col {
            text-align: left !important;
            font-weight: 700;
            background: #fafafb !important;
            min-width: 200px;
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .reservation-bar {
            border-radius: 8px;
            padding: 6px 12px;
            font-weight: 600;
            font-size: 0.8rem;
            text-align: left;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            display: block;
            text-decoration: none;
            transition: all 0.2s ease;
            box-shadow: var(--shadow-sm);
        }
        .reservation-bar:hover {
            transform: translateY(-1px);
            box-shadow: var(--shadow-md);
            filter: brightness(0.95);
        }
        
        /* Colori per gli stati delle prenotazioni */
        .res-confermata {
            background-color: var(--accent-soft);
            color: var(--accent-primary);
            border-left: 4px solid var(--accent-primary);
        }
        .res-in-corso {
            background-color: #ecfdf5;
            color: var(--success);
            border-left: 4px solid var(--success);
        }
        .res-conclusa {
            background-color: #f1f5f9;
            color: var(--text-soft);
            border-left: 4px solid var(--text-soft);
        }
        .res-noshow {
            background-color: #f3e8ff;
            color: #7c3aed;
            border-left: 4px solid #7c3aed;
        }

        .cell-free {
            transition: background-color 0.15s ease;
        }
        .cell-free:hover {
            background-color: var(--accent-soft) !important;
            cursor: pointer;
        }
        .cell-free a {
            display: block;
            width: 100%;
            height: 100%;
            text-decoration: none;
            color: transparent;
            font-weight: 700;
            font-size: 1.1rem;
        }
        .cell-free:hover a {
            color: var(--accent-primary);
        }
    </style>
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <!-- CONTROLLI DI NAVIGAZIONE DATE -->
    <div class="card mb-4">
        <div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
            <div>
                <h3 class="mb-1 font-bold text-accent-primary">Planner Tabellone</h3>
                <p class="text-soft mb-0">Visualizzazione grafica e intuitiva dello stato di occupazione delle camere.</p>
            </div>
            
            <form method="GET" class="row g-2 align-items-end w-100 w-md-auto">
                <input type="hidden" name="start_date" value="<?= htmlspecialchars($start_date_str) ?>">
                
                <div class="col-md-3 col-6">
                    <label class="form-label" style="font-size:0.7rem; font-weight:700; text-transform:uppercase;">Visualizzazione</label>
                    <select name="range" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="7" <?= $range === 7 ? 'selected' : '' ?>>7 Giorni (Settimana)</option>
                        <option value="14" <?= $range === 14 ? 'selected' : '' ?>>14 Giorni (2 Settimane)</option>
                        <option value="30" <?= $range === 30 ? 'selected' : '' ?>>30 Giorni (Mese)</option>
                    </select>
                </div>
                
                <div class="col-md-3 col-6">
                    <label class="form-label" style="font-size:0.7rem; font-weight:700; text-transform:uppercase;">Tipologia</label>
                    <select name="tipologia" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Tutte le tipologie</option>
                        <option value="Singola" <?= $filtro_tipologia === 'Singola' ? 'selected' : '' ?>>Singola</option>
                        <option value="Doppia" <?= $filtro_tipologia === 'Doppia' ? 'selected' : '' ?>>Doppia</option>
                        <option value="Matrimoniale" <?= $filtro_tipologia === 'Matrimoniale' ? 'selected' : '' ?>>Matrimoniale</option>
                        <option value="Tripla" <?= $filtro_tipologia === 'Tripla' ? 'selected' : '' ?>>Tripla</option>
                        <option value="Suite" <?= $filtro_tipologia === 'Suite' ? 'selected' : '' ?>>Suite</option>
                    </select>
                </div>

                <div class="col-md-3 col-6">
                    <label class="form-label" style="font-size:0.7rem; font-weight:700; text-transform:uppercase;">Stato Pulizie</label>
                    <select name="stato_pulizia" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Tutti gli stati</option>
                        <option value="Pulita" <?= $filtro_stato === 'Pulita' ? 'selected' : '' ?>>Pulita</option>
                        <option value="Da pulire" <?= $filtro_stato === 'Da pulire' ? 'selected' : '' ?>>Da pulire</option>
                        <option value="In manutenzione" <?= $filtro_stato === 'In manutenzione' ? 'selected' : '' ?>>In manutenzione</option>
                    </select>
                </div>

                <div class="col-md-3 col-6 d-flex gap-1 justify-content-end align-items-center mt-2 mt-md-0">
                    <a href="?start_date=<?= $prev_week ?>&range=<?= $range ?>&tipologia=<?= urlencode($filtro_tipologia) ?>&stato_pulizia=<?= urlencode($filtro_stato) ?>" class="btn btn-sm btn-edit px-2" title="Precedenti">◀</a>
                    <a href="planner.php?range=<?= $range ?>" class="btn btn-sm btn-filters px-2">Oggi</a>
                    <a href="?start_date=<?= $next_week ?>&range=<?= $range ?>&tipologia=<?= urlencode($filtro_tipologia) ?>&stato_pulizia=<?= urlencode($filtro_stato) ?>" class="btn btn-sm btn-edit px-2" title="Successivi">▶</a>
                </div>
            </form>
        </div>
    </div>

    <!-- LEGENDA STATI -->
    <div class="d-flex flex-wrap gap-3 mb-3 justify-content-end px-2" style="font-size: 0.8rem; font-weight: 600;">
        <span class="d-flex align-items-center gap-1"><span style="width:12px; height:12px; border-radius:3px; background-color: var(--accent-soft); border-left:3px solid var(--accent-primary); display:inline-block;"></span> Confermata</span>
        <span class="d-flex align-items-center gap-1"><span style="width:12px; height:12px; border-radius:3px; background-color: #ecfdf5; border-left:3px solid var(--success); display:inline-block;"></span> Check-in (In corso)</span>
        <span class="d-flex align-items-center gap-1"><span style="width:12px; height:12px; border-radius:3px; background-color: #f1f5f9; border-left:3px solid var(--text-soft); display:inline-block;"></span> Check-out (Archiviata)</span>
        <span class="d-flex align-items-center gap-1"><span style="width:12px; height:12px; border-radius:3px; background-color: #f3e8ff; border-left:3px solid #7c3aed; display:inline-block;"></span> No-show</span>
    </div>

    <!-- GRIGLIA PLANNER (TAPE CHART) -->
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered planner-table align-middle mb-0">
                    <thead>
                        <!-- RIGA 1: Intestazione mese -->
                        <tr>
                            <th class="planner-room-col" style="background:#f8fafc;">Camere \ Date</th>
                            <?php 
                            $current_month = "";
                            $cols_span = 0;
                            $header_months = [];
                            foreach ($days as $d) {
                                $month_name = date('F Y', strtotime($d['date']));
                                // Traduciamo i mesi
                                $dizionario_mesi = [
                                    'January' => 'Gennaio', 'February' => 'Febbraio', 'March' => 'Marzo',
                                    'April' => 'Aprile', 'May' => 'Maggio', 'June' => 'Giugno',
                                    'July' => 'Luglio', 'August' => 'Agosto', 'September' => 'Settembre',
                                    'October' => 'Ottobre', 'November' => 'Novembre', 'December' => 'Dicembre'
                                ];
                                $month_name_it = strtr($month_name, $dizionario_mesi);

                                if ($month_name_it !== $current_month) {
                                    if ($current_month !== "") {
                                        $header_months[] = ['name' => $current_month, 'span' => $cols_span];
                                    }
                                    $current_month = $month_name_it;
                                    $cols_span = 1;
                                } else {
                                    $cols_span++;
                                }
                            }
                            $header_months[] = ['name' => $current_month, 'span' => $cols_span];
                            
                            foreach ($header_months as $hm):
                            ?>
                                <th colspan="<?= $hm['span'] ?>" style="background:#f1f5f9; font-size:0.85rem; border-bottom: 2px solid var(--border-soft);"><?= $hm['name'] ?></th>
                            <?php endforeach; ?>
                        </tr>
                        <!-- RIGA 2: Intestazione giorni -->
                        <tr>
                            <th class="planner-room-col" style="background:#fafafb;">Elenco Camere</th>
                            <?php foreach ($days as $d): 
                                $nome_giorno = $dizionario_giorni[$d['day_name']];
                                $oggi_class = ($d['date'] === date('Y-m-d')) ? 'table-primary font-bold text-accent-primary' : '';
                            ?>
                                <th class="<?= $oggi_class ?>" style="font-size:0.75rem;">
                                    <div><?= $nome_giorno ?></div>
                                    <div style="font-size: 1rem; font-weight:700;"><?= $d['day_num'] ?></div>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($rooms) > 0): ?>
                            <?php foreach ($rooms as $room): ?>
                                <tr>
                                    <!-- Cella con nome camera -->
                                    <td class="planner-room-col">
                                        <div class="font-bold" style="font-size:0.9rem;"><?= htmlspecialchars($room['NomeNumero']) ?></div>
                                        <div class="text-soft" style="font-size:0.75rem; font-weight:600;">
                                            <?= htmlspecialchars($room['Tipologia']) ?> • <?= number_format($room['PrezzoBaseNotte'], 2, ',', '.') ?> €
                                        </div>
                                    </td>

                                    <!-- Render dei giorni per la camera corrente -->
                                    <?php 
                                    $id_camera = $room['ID_Camere'];
                                    $room_bookings = isset($bookings_by_room[$id_camera]) ? $bookings_by_room[$id_camera] : [];

                                    for ($i = 0; $i < $range; $i++) {
                                        $current_day = $days[$i]['date'];
                                        $booking_found = null;

                                        // Cerchiamo se c'è una prenotazione in questo giorno
                                        foreach ($room_bookings as $booking) {
                                            $checkin = $booking['DataCheckIn'];
                                            $checkout = $booking['DataCheckOut'];
                                            
                                            // La prenotazione copre questo giorno se il giorno corrente è compreso tra checkin (incluso) e checkout (escluso)
                                            if ($current_day >= $checkin && $current_day < $checkout) {
                                                $booking_found = $booking;
                                                break;
                                            }
                                        }

                                        if ($booking_found) {
                                            // Scegliamo la classe in base allo stato della prenotazione
                                            $bar_class = 'res-confermata';
                                            if ($booking_found['Stato'] === 'Check-In effettuato') $bar_class = 'res-in-corso';
                                            if ($booking_found['Stato'] === 'Check-out effettuato') $bar_class = 'res-conclusa';
                                            if ($booking_found['Stato'] === 'No-show') $bar_class = 'res-noshow';

                                            $is_first_day = ($booking_found['DataCheckIn'] === $current_day || $i === 0);
                                            $text_to_show = $is_first_day ? htmlspecialchars($booking_found['Cognome']) : '•';
                                            ?>
                                            <td style="padding: 4px; background-color:#ffffff;">
                                                <a href="modifica_prenotazione.php?id=<?= $booking_found['ID_Prenotazione'] ?>" class="reservation-bar <?= $bar_class ?>" title="Prenotazione #<?= $booking_found['ID_Prenotazione'] ?> - <?= htmlspecialchars($booking_found['Cognome'] . ' ' . $booking_found['Nome']) ?>. Dal: <?= date('d/m', strtotime($booking_found['DataCheckIn'])) ?> Al: <?= date('d/m', strtotime($booking_found['DataCheckOut'])) ?>">
                                                    <?= $text_to_show ?>
                                                </a>
                                            </td>
                                            <?php
                                        } else {
                                            // Cella vuota (camera libera) -> Cliccabile per inserire prenotazione
                                            ?>
                                            <td class="cell-free" title="Camera libera. Clicca per prenotare.">
                                                <a href="inserisci_prenotazione.php?ID_Camera=<?= $id_camera ?>&DataCheckIn=<?= $current_day ?>">+</a>
                                            </td>
                                            <?php
                                        }
                                    }
                                    ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="15" class="text-center">Nessuna camera registrata nel database.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end mt-4">
        <a href="../index.php" class="btn btn-edit">Indietro alla Dashboard</a>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
