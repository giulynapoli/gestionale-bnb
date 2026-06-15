<?php
include '../config.php';
session_start();

// Controllo sessione e permessi (Solo Manager)
if (!isset($_SESSION['logged_in'])) {
    header("Location: ../login.php");
    exit;
}
if ($_SESSION['ruolo'] !== 'Manager') {
    header("Location: ../index.php?error=accesso_negato");
    exit;
}

// Filtri e Parametri di visualizzazione
$current_y = (int)date('Y');
$current_m = date('m');

// Caricamento anni disponibili per il filtro
$stmt_years = $conn->query("
    SELECT DISTINCT YEAR(DataCheckIn) AS Y FROM prenotazioni 
    UNION 
    SELECT DISTINCT YEAR(DataCheckOut) AS Y FROM prenotazioni
    ORDER BY Y DESC
");
$years = $stmt_years->fetchAll(PDO::FETCH_COLUMN);
if (!in_array($current_y, $years)) {
    $years[] = $current_y;
}
sort($years);
$years = array_reverse($years);

$year = isset($_GET['year']) ? (int)$_GET['year'] : $current_y;
$month = isset($_GET['month']) ? $_GET['month'] : $current_m;
if ($month !== 'All') {
    $month = str_pad((int)$month, 2, '0', STR_PAD_LEFT);
}

$grouping = isset($_GET['grouping']) ? $_GET['grouping'] : ($month === 'All' ? 'monthly' : 'daily');
if ($month === 'All' && $grouping === 'daily') {
    $grouping = 'monthly';
}

// Calcolo intervallo di date
if ($month === 'All') {
    $start_date = "$year-01-01";
    $end_date = "$year-12-31";
} else {
    $start_date = "$year-$month-01";
    $end_date = date('Y-m-t', strtotime($start_date));
}

// Numero totale di camere
$stmt_rooms_count = $conn->query("SELECT COUNT(*) FROM camere");
$total_rooms = (int)$stmt_rooms_count->fetchColumn();

// Mappatura camere per ID (per avere info costanti)
$stmt_all_rooms = $conn->query("SELECT * FROM camere");
$rooms = $stmt_all_rooms->fetchAll(PDO::FETCH_ASSOC);
$rooms_by_id = [];
foreach ($rooms as $r) {
    $rooms_by_id[$r['ID_Camere']] = $r;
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

// Estrazione delle prenotazioni attive nell'intervallo
$stmt_res = $conn->prepare("
    SELECT p.*, o.Nome, o.Cognome, c.PrezzoBaseNotte, c.NomeNumero
    FROM prenotazioni p
    JOIN ospiti o ON p.ID_Ospite = o.ID_Ospite
    JOIN camere c ON p.ID_Camera = c.ID_Camere
    WHERE p.Stato != 'Annullata'
      AND p.DataCheckIn <= :end_date
      AND p.DataCheckOut >= :start_date
");
$stmt_res->execute([
    ':end_date' => $end_date,
    ':start_date' => $start_date
]);
$reservations = $stmt_res->fetchAll(PDO::FETCH_ASSOC);

// Calcolo dei servizi extra collegati a ciascuna prenotazione estratta
$res_ids = array_column($reservations, 'ID_Prenotazione');
$services_by_res = [];
if (!empty($res_ids)) {
    $in_clause = implode(',', array_fill(0, count($res_ids), '?'));
    $stmt_serv = $conn->prepare("
        SELECT dp.*, se.NomeServizio
        FROM dettagli_prenotazione dp
        JOIN servizi_extra se ON dp.ID_Servizio = se.ID_Servizio
        WHERE dp.ID_Prenotazione IN ($in_clause)
    ");
    $stmt_serv->execute($res_ids);
    $services = $stmt_serv->fetchAll(PDO::FETCH_ASSOC);
    foreach ($services as $s) {
        $services_by_res[$s['ID_Prenotazione']][] = $s;
    }
}

// Arricchimento dati prenotazione con totale servizi e sconti
foreach ($reservations as &$res) {
    $id = $res['ID_Prenotazione'];
    $res['ServiziTotale'] = 0.0;
    if (isset($services_by_res[$id])) {
        foreach ($services_by_res[$id] as $s) {
            $res['ServiziTotale'] += (float)$s['PrezzoFinale'] * (int)$s['Quantità'];
        }
    }
    
    // Calcoliamo il costo totale stanza dell'intero soggiorno per determinare lo sconto corretto
    $res_checkin_t = strtotime($res['DataCheckIn']);
    $res_checkout_t = strtotime($res['DataCheckOut']);
    $res_total_room_cost = 0.0;
    for ($day_t = $res_checkin_t; $day_t < $res_checkout_t; $day_t += 86400) {
        $day_price = (float)$res['PrezzoBaseNotte'];
        $m = (int)date('m', $day_t);
        $dow = (int)date('N', $day_t);
        if (in_array($m, [6, 7, 8, 12])) {
            $day_price *= 1.20;
        }
        if (in_array($dow, [5, 6])) {
            $day_price *= 1.15;
        }
        $res_total_room_cost += $day_price;
    }
    
    $res_total_services_cost = (float)$res['ServiziTotale'];
    $res_total_cost = $res_total_room_cost + $res_total_services_cost;
    
    $sconto_valore = (float)$res['ScontoValore'];
    $sconto_tipo = $res['ScontoTipo'];
    $sconto_total = 0.0;
    if ($sconto_valore > 0) {
        if ($sconto_tipo === 'Percentuale') {
            $sconto_total = $res_total_cost * ($sconto_valore / 100);
        } else {
            $sconto_total = $sconto_valore;
        }
        if ($sconto_total > $res_total_cost) {
            $sconto_total = $res_total_cost;
        }
    }
    
    $net_factor = ($res_total_cost > 0) ? ($res_total_cost - $sconto_total) / $res_total_cost : 1.0;
    
    $res['NetFactor'] = $net_factor;
    $res['ServiziTotaleNetto'] = $res['ServiziTotale'] * $net_factor;
}
unset($res);

// Inizializzazione timeline giornaliera del periodo
$days_data = [];
$start_time = strtotime($start_date);
$end_time = strtotime($end_date);
$current_time = $start_time;
while ($current_time <= $end_time) {
    $date_str = date('Y-m-d', $current_time);
    $days_data[$date_str] = [
        'occupied_rooms' => 0,
        'room_revenue' => 0.0,
        'city_tax' => 0.0,
    ];
    $current_time = strtotime('+1 day', $current_time);
}

// Distribuzione giorno per giorno dei costi camera e della tassa soggiorno
foreach ($reservations as $res) {
    $checkin_t = strtotime($res['DataCheckIn']);
    $checkout_t = strtotime($res['DataCheckOut']);
    $net_factor = $res['NetFactor'];
    
    // Cicliamo per ogni notte del soggiorno
    for ($day_t = $checkin_t; $day_t < $checkout_t; $day_t += 86400) {
        $day_str = date('Y-m-d', $day_t);
        if (isset($days_data[$day_str])) {
            $days_data[$day_str]['occupied_rooms']++;
            
            // Calcolo prezzo camera del giorno corrente (con maggiorazioni) e applicazione sconto
            $day_price = (float)$res['PrezzoBaseNotte'];
            $m = (int)date('m', $day_t);
            $dow = (int)date('N', $day_t);
            if (in_array($m, [6, 7, 8, 12])) {
                $day_price *= 1.20;
            }
            if (in_array($dow, [5, 6])) {
                $day_price *= 1.15;
            }
            $days_data[$day_str]['room_revenue'] += $day_price * $net_factor;
            
            // Tassa di soggiorno
            if (!$res['EsenteTassaSoggiorno']) {
                $days_data[$day_str]['city_tax'] += (int)$res['NumeroOspiti'] * $tassa_imposta;
            }
        }
    }
}

// Raggruppamento per visualizzazione (Day / Week / Month)
$grouped = [];

if ($grouping === 'daily') {
    foreach ($days_data as $date => $data) {
        $grouped[$date] = [
            'label' => date('d/m/Y', strtotime($date)),
            'occupied_nights' => $data['occupied_rooms'],
            'room_revenue' => $data['room_revenue'],
            'city_tax' => $data['city_tax'],
            'services_revenue' => 0.0,
            'day_count' => 1
        ];
    }
    foreach ($reservations as $res) {
        $checkin_date = $res['DataCheckIn'];
        if (isset($grouped[$checkin_date])) {
            $grouped[$checkin_date]['services_revenue'] += $res['ServiziTotaleNetto'];
        }
    }
} elseif ($grouping === 'weekly') {
    foreach ($days_data as $date => $data) {
        $time = strtotime($date);
        $y_iso = date('o', $time);
        $w_num = date('W', $time);
        $week_key = $y_iso . '-W' . $w_num;
        
        if (!isset($grouped[$week_key])) {
            $mon = date('d/m', strtotime("{$y_iso}-W{$w_num}-1"));
            $sun = date('d/m', strtotime("{$y_iso}-W{$w_num}-7"));
            $grouped[$week_key] = [
                'label' => "Settimana $w_num ($mon - $sun)",
                'occupied_nights' => 0,
                'room_revenue' => 0.0,
                'city_tax' => 0.0,
                'services_revenue' => 0.0,
                'day_count' => 0
            ];
        }
        $grouped[$week_key]['occupied_nights'] += $data['occupied_rooms'];
        $grouped[$week_key]['room_revenue'] += $data['room_revenue'];
        $grouped[$week_key]['city_tax'] += $data['city_tax'];
        $grouped[$week_key]['day_count']++;
    }
    foreach ($reservations as $res) {
        $checkin_date = $res['DataCheckIn'];
        $time = strtotime($checkin_date);
        $y_iso = date('o', $time);
        $w_num = date('W', $time);
        $week_key = $y_iso . '-W' . $w_num;
        if (isset($grouped[$week_key])) {
            $grouped[$week_key]['services_revenue'] += $res['ServiziTotaleNetto'];
        }
    }
} else { // monthly
    foreach ($days_data as $date => $data) {
        $month_key = date('Y-m', strtotime($date));
        if (!isset($grouped[$month_key])) {
            $diz_mesi = [
                '01' => 'Gennaio', '02' => 'Febbraio', '03' => 'Marzo', '04' => 'Aprile',
                '05' => 'Maggio', '06' => 'Giugno', '07' => 'Luglio', '08' => 'Agosto',
                '09' => 'Settembre', '10' => 'Ottobre', '11' => 'Novembre', '12' => 'Dicembre'
            ];
            $m_num = date('m', strtotime($date));
            $y_num = date('Y', strtotime($date));
            $label = $diz_mesi[$m_num] . ' ' . $y_num;
            $grouped[$month_key] = [
                'label' => $label,
                'occupied_nights' => 0,
                'room_revenue' => 0.0,
                'city_tax' => 0.0,
                'services_revenue' => 0.0,
                'day_count' => 0
            ];
        }
        $grouped[$month_key]['occupied_nights'] += $data['occupied_rooms'];
        $grouped[$month_key]['room_revenue'] += $data['room_revenue'];
        $grouped[$month_key]['city_tax'] += $data['city_tax'];
        $grouped[$month_key]['day_count']++;
    }
    foreach ($reservations as $res) {
        $checkin_date = $res['DataCheckIn'];
        $month_key = date('Y-m', strtotime($checkin_date));
        if (isset($grouped[$month_key])) {
            $grouped[$month_key]['services_revenue'] += $res['ServiziTotaleNetto'];
        }
    }
}

// Totali Generali per KPI
$total_days_in_period = count($days_data);
$total_available_nights = $total_rooms * $total_days_in_period;

$total_occupied_nights = 0;
$total_room_revenue = 0.0;
$total_city_tax = 0.0;
$total_services_revenue = 0.0;

foreach ($days_data as $date => $data) {
    $total_occupied_nights += $data['occupied_rooms'];
    $total_room_revenue += $data['room_revenue'];
    $total_city_tax += $data['city_tax'];
}

foreach ($reservations as $res) {
    $checkin_date = $res['DataCheckIn'];
    if ($checkin_date >= $start_date && $checkin_date <= $end_date) {
        $total_services_revenue += $res['ServiziTotaleNetto'];
    }
}

$total_overall_revenue = $total_room_revenue + $total_services_revenue;

// Indicatori Chiave (KPI)
$adr = $total_occupied_nights > 0 ? $total_room_revenue / $total_occupied_nights : 0.0;
$revpar = $total_available_nights > 0 ? $total_room_revenue / $total_available_nights : 0.0;
$occupancy_rate = $total_available_nights > 0 ? ($total_occupied_nights / $total_available_nights) * 100 : 0.0;

// Statistiche Canali di Prenotazione
$channel_counts = ['Diretto' => 0, 'Booking' => 0, 'Airbnb' => 0, 'Expedia' => 0, 'Altro' => 0];
$channel_revenue = ['Diretto' => 0.0, 'Booking' => 0.0, 'Airbnb' => 0.0, 'Expedia' => 0.0, 'Altro' => 0.0];

foreach ($reservations as $res) {
    $checkin_date = $res['DataCheckIn'];
    if ($checkin_date >= $start_date && $checkin_date <= $end_date) {
        $chan = $res['Canale'];
        if (isset($channel_counts[$chan])) {
            $channel_counts[$chan]++;
            
            // Calcoliamo la porzione del costo camera nel periodo corrente
            $res_room_rev_in_period = 0.0;
            $res_checkin_t = strtotime($res['DataCheckIn']);
            $res_checkout_t = strtotime($res['DataCheckOut']);
            for ($day_t = $res_checkin_t; $day_t < $res_checkout_t; $day_t += 86400) {
                $day_str = date('Y-m-d', $day_t);
                if ($day_str >= $start_date && $day_str <= $end_date) {
                    $day_price = (float)$res['PrezzoBaseNotte'];
                    $m = (int)date('m', $day_t);
                    $dow = (int)date('N', $day_t);
                    if (in_array($m, [6, 7, 8, 12])) {
                        $day_price *= 1.20;
                    }
                    if (in_array($dow, [5, 6])) {
                        $day_price *= 1.15;
                    }
                    $res_room_rev_in_period += $day_price;
                }
            }
            $net_factor = $res['NetFactor'];
            $channel_revenue[$chan] += ($res_room_rev_in_period * $net_factor) + $res['ServiziTotaleNetto'];
        }
    }
}

// Incassato Reale da Cassa (Flusso Monetario)
$stmt_payments = $conn->prepare("
    SELECT cp.*
    FROM `cassa/pagamenti` cp
    WHERE cp.DataOraPagamento >= :start_datetime
      AND cp.DataOraPagamento <= :end_datetime
");
$stmt_payments->execute([
    ':start_datetime' => "$start_date 00:00:00",
    ':end_datetime' => "$end_date 23:59:59"
]);
$payments = $stmt_payments->fetchAll(PDO::FETCH_ASSOC);

$payment_counts = ['Contanti' => 0, 'Carta' => 0, 'Bonifico' => 0, 'PayPal' => 0];
$payment_totals = ['Contanti' => 0.0, 'Carta' => 0.0, 'Bonifico' => 0.0, 'PayPal' => 0.0];

foreach ($payments as $p) {
    $metodo = $p['MetodoPagamento'];
    $tipo = $p['Tipo'];
    $importo = (float)$p['Importo'];
    
    if (isset($payment_counts[$metodo])) {
        $payment_counts[$metodo]++;
        if ($tipo === 'Rimborso') {
            $payment_totals[$metodo] -= $importo;
        } else {
            $payment_totals[$metodo] += $importo;
        }
    }
}

// ESPORTAZIONE IN CSV (Se richiesto)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    ob_end_clean();
    $filename = "report_gestione_{$year}_{$month}.csv";
    
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header('Pragma: no-cache');
    header('Expires: 0');
    
    // BOM UTF-8 per compatibilità Excel
    echo "\xEF\xBB\xBF";
    
    $output_stream = fopen('php://output', 'w');
    
    // Intestazione
    fputcsv($output_stream, [
        'Periodo',
        'Notti Occupate',
        'Ricavo Camere (EUR)',
        'Ricavo Servizi (EUR)',
        'Tassa Soggiorno (EUR)',
        'Ricavo Totale (EUR)',
        'Tasso Occupazione (%)',
        'ADR (EUR)',
        'RevPAR (EUR)'
    ], ';');
    
    foreach ($grouped as $k => $row) {
        $row_available = $total_rooms * $row['day_count'];
        $row_occupancy = $row_available > 0 ? ($row['occupied_nights'] / $row_available) * 100 : 0;
        $row_adr = $row['occupied_nights'] > 0 ? $row['room_revenue'] / $row['occupied_nights'] : 0;
        $row_revpar = $row_available > 0 ? $row['room_revenue'] / $row_available : 0;
        $row_total = $row['room_revenue'] + $row['services_revenue'];
        
        fputcsv($output_stream, [
            $row['label'],
            $row['occupied_nights'],
            number_format($row['room_revenue'], 2, ',', ''),
            number_format($row['services_revenue'], 2, ',', ''),
            number_format($row['city_tax'], 2, ',', ''),
            number_format($row_total, 2, ',', ''),
            number_format($row_occupancy, 1, ',', ''),
            number_format($row_adr, 2, ',', ''),
            number_format($row_revpar, 2, ',', '')
        ], ';');
    }
    
    fputcsv($output_stream, [], ';');
    
    // Riga Totale
    fputcsv($output_stream, [
        'TOTALE PERIODO',
        $total_occupied_nights,
        number_format($total_room_revenue, 2, ',', ''),
        number_format($total_services_revenue, 2, ',', ''),
        number_format($total_city_tax, 2, ',', ''),
        number_format($total_overall_revenue, 2, ',', ''),
        number_format($occupancy_rate, 1, ',', ''),
        number_format($adr, 2, ',', ''),
        number_format($revpar, 2, ',', '')
    ], ';');
    
    fclose($output_stream);
    exit;
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Report di Gestione - PMS B&B</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
    <style>
        .kpi-card {
            border: 1px solid var(--border-soft);
            border-radius: 12px;
            padding: 20px;
            background: white;
            box-shadow: var(--shadow-sm);
            transition: all 0.2s ease;
            position: relative;
            overflow: hidden;
        }
        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        .kpi-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: var(--accent-primary);
        }
        .kpi-card.kpi-success::before {
            background: var(--success);
        }
        .kpi-card.kpi-warning::before {
            background: var(--warning);
        }
        .kpi-title {
            font-size: 0.75rem;
            text-transform: uppercase;
            font-weight: 700;
            color: var(--text-soft);
            margin-bottom: 8px;
            letter-spacing: 0.5px;
        }
        .kpi-val {
            font-size: 1.6rem;
            font-weight: 800;
            color: var(--text-main);
            margin-bottom: 4px;
        }
        .kpi-desc {
            font-size: 0.75rem;
            color: var(--text-soft);
            font-weight: 500;
        }
        .stat-bar {
            height: 8px;
            border-radius: 4px;
            background-color: var(--bg-card-soft);
            overflow: hidden;
            margin-top: 6px;
        }
        .stat-bar-fill {
            height: 100%;
            background-color: var(--accent-primary);
            border-radius: 4px;
        }
    </style>
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <!-- CONTROLLI DI FILTRO -->
    <div class="card mb-4">
        <div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
            <div>
                <h3 class="mb-1 font-bold text-accent-primary">Report di Gestione</h3>
                <p class="text-soft mb-0">Analisi economica, metriche alberghiere (ADR, RevPAR) e canali di vendita.</p>
            </div>
            
            <a href="../index.php" class="btn btn-edit btn-sm text-nowrap">Indietro alla Dashboard</a>
            
            <form method="GET" class="row g-2 align-items-end w-100 w-md-auto">
                <div class="col-md-3 col-6">
                    <label class="form-label" style="font-size:0.7rem; font-weight:700; text-transform:uppercase;">Anno</label>
                    <select name="year" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach ($years as $y): ?>
                            <option value="<?= $y ?>" <?= $year === (int)$y ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-3 col-6">
                    <label class="form-label" style="font-size:0.7rem; font-weight:700; text-transform:uppercase;">Mese</label>
                    <select name="month" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="All" <?= $month === 'All' ? 'selected' : '' ?>>Tutto l'anno</option>
                        <?php 
                        $nomi_mesi = [
                            1 => 'Gennaio', 2 => 'Febbraio', 3 => 'Marzo', 4 => 'Aprile',
                            5 => 'Maggio', 6 => 'Giugno', 7 => 'Luglio', 8 => 'Agosto',
                            9 => 'Settembre', 10 => 'Ottobre', 11 => 'Novembre', 12 => 'Dicembre'
                        ];
                        foreach ($nomi_mesi as $num => $nome): 
                            $val = str_pad($num, 2, '0', STR_PAD_LEFT);
                        ?>
                            <option value="<?= $val ?>" <?= $month === $val ? 'selected' : '' ?>><?= $nome ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3 col-6">
                    <label class="form-label" style="font-size:0.7rem; font-weight:700; text-transform:uppercase;">Raggruppamento</label>
                    <select name="grouping" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php if ($month !== 'All'): ?>
                            <option value="daily" <?= $grouping === 'daily' ? 'selected' : '' ?>>Giornaliero</option>
                        <?php endif; ?>
                        <option value="weekly" <?= $grouping === 'weekly' ? 'selected' : '' ?>>Settimanale</option>
                        <option value="monthly" <?= $grouping === 'monthly' ? 'selected' : '' ?>>Mensile</option>
                    </select>
                </div>

                <div class="col-md-3 col-6 d-flex gap-1">
                    <button type="submit" class="btn btn-sm btn-filters flex-fill">Aggiorna</button>
                    <a href="?year=<?= $year ?>&month=<?= $month ?>&grouping=<?= $grouping ?>&export=csv" class="btn btn-sm btn-insert px-3" title="Esporta in CSV Excel">
                        📥 CSV
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- CARDS DEGLI INDICATORI PRINCIPALI (KPI) -->
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-6">
            <div class="kpi-card">
                <div class="kpi-title">Ricavi Totali</div>
                <div class="kpi-val text-accent-primary"><?= number_format($total_overall_revenue, 2, ',', '.') ?> €</div>
                <div class="kpi-desc">Camere: <?= number_format($total_room_revenue, 2, ',', '.') ?> € • Extra: <?= number_format($total_services_revenue, 2, ',', '.') ?> €</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="kpi-card kpi-success">
                <div class="kpi-title">Occupazione Camere</div>
                <div class="kpi-val text-success"><?= number_format($occupancy_rate, 1, ',', '.') ?>%</div>
                <div class="kpi-desc">Notti: <?= $total_occupied_nights ?> / <?= $total_available_nights ?> vendute</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="kpi-card">
                <div class="kpi-title">ADR (Average Daily Rate)</div>
                <div class="kpi-val"><?= number_format($adr, 2, ',', '.') ?> €</div>
                <div class="kpi-desc">Tariffa media giornaliera per camera</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="kpi-card kpi-warning">
                <div class="kpi-title">RevPAR</div>
                <div class="kpi-val text-warning"><?= number_format($revpar, 2, ',', '.') ?> €</div>
                <div class="kpi-desc">Ricavo medio per camera disponibile</div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- TABELLA DI DETTAGLIO RAGGRUPPATI -->
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="mb-0">Dettaglio Rendiconto Economico (<?= htmlspecialchars($grouping) ?>)</span>
                    <span class="badge bg-light text-dark border">Valori in EUR (€)</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Periodo</th>
                                    <th class="text-center">Notti Occ.</th>
                                    <th class="text-end">Ricavo Camere</th>
                                    <th class="text-end">Servizi Extra</th>
                                    <th class="text-end">Tassa Soggiorno</th>
                                    <th class="text-center">Occ. %</th>
                                    <th class="text-end">ADR</th>
                                    <th class="text-end">RevPAR</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($grouped)): ?>
                                    <?php 
                                    foreach ($grouped as $key => $row): 
                                        $row_available = $total_rooms * $row['day_count'];
                                        $row_occ = $row_available > 0 ? ($row['occupied_nights'] / $row_available) * 100 : 0;
                                        $row_adr = $row['occupied_nights'] > 0 ? $row['room_revenue'] / $row['occupied_nights'] : 0;
                                        $row_rev = $row_available > 0 ? $row['room_revenue'] / $row_available : 0;
                                    ?>
                                        <tr>
                                            <td class="font-bold"><?= htmlspecialchars($row['label']) ?></td>
                                            <td class="text-center"><?= $row['occupied_nights'] ?></td>
                                            <td class="text-end font-semibold"><?= number_format($row['room_revenue'], 2, ',', '.') ?> €</td>
                                            <td class="text-end"><?= number_format($row['services_revenue'], 2, ',', '.') ?> €</td>
                                            <td class="text-end text-soft"><?= number_format($row['city_tax'], 2, ',', '.') ?> €</td>
                                            <td class="text-center">
                                                <span class="badge bg-light text-dark border"><?= number_format($row_occ, 1, ',', '.') ?>%</span>
                                            </td>
                                            <td class="text-end font-semibold text-accent-primary"><?= number_format($row_adr, 2, ',', '.') ?> €</td>
                                            <td class="text-end text-warning"><?= number_format($row_rev, 2, ',', '.') ?> €</td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-soft py-4">Nessun dato registrato per il periodo selezionato.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                            <tfoot>
                                <tr class="table-light font-bold">
                                    <td>TOTALE</td>
                                    <td class="text-center"><?= $total_occupied_nights ?></td>
                                    <td class="text-end"><?= number_format($total_room_revenue, 2, ',', '.') ?> €</td>
                                    <td class="text-end"><?= number_format($total_services_revenue, 2, ',', '.') ?> €</td>
                                    <td class="text-end"><?= number_format($total_city_tax, 2, ',', '.') ?> €</td>
                                    <td class="text-center"><?= number_format($occupancy_rate, 1, ',', '.') ?>%</td>
                                    <td class="text-end text-accent-primary"><?= number_format($adr, 2, ',', '.') ?> €</td>
                                    <td class="text-end text-warning"><?= number_format($revpar, 2, ',', '.') ?> €</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- STATISTICHE CANALI E METODI DI PAGAMENTO -->
        <div class="col-lg-4 d-flex flex-column gap-4">
            <!-- Canali di prenotazione -->
            <div class="card flex-fill">
                <div class="card-header">Analisi Canali di Vendita</div>
                <div class="card-body">
                    <?php 
                    $total_channels_count = array_sum($channel_counts);
                    foreach ($channel_counts as $chan => $count):
                        $pct = $total_channels_count > 0 ? ($count / $total_channels_count) * 100 : 0;
                        $rev = $channel_revenue[$chan];
                    ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center" style="font-size:0.85rem;">
                                <span class="font-bold"><?= $chan ?> <small class="text-soft">(<?= $count ?> pre.)</small></span>
                                <span class="font-semibold text-accent-primary"><?= number_format($rev, 2, ',', '.') ?> € (<?= number_format($pct, 0) ?>%)</span>
                            </div>
                            <div class="stat-bar">
                                <div class="stat-bar-fill" style="width: <?= $pct ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Metodi di pagamento cassa -->
            <div class="card flex-fill">
                <div class="card-header">Flusso di Cassa per Metodo</div>
                <div class="card-body">
                    <?php 
                    $total_cash_flow = array_sum($payment_totals);
                    foreach ($payment_totals as $metodo => $total):
                        $pct = $total_cash_flow > 0 ? (max(0, $total) / max(0.01, $total_cash_flow)) * 100 : 0;
                        $count = $payment_counts[$metodo];
                    ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center" style="font-size:0.85rem;">
                                <span class="font-bold"><?= $metodo ?> <small class="text-soft">(<?= $count ?> trans.)</small></span>
                                <span class="font-semibold text-success"><?= number_format($total, 2, ',', '.') ?> €</span>
                            </div>
                            <div class="stat-bar">
                                <div class="stat-bar-fill bg-success" style="width: <?= $pct ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
