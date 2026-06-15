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

$error = "";

// Carichiamo la lista degli ospiti per il dropdown
$ospiti_query = "SELECT ID_Ospite, Nome, Cognome, Email FROM ospiti ORDER BY Cognome ASC";
$ospiti_result = $conn->query($ospiti_query)->fetchAll();

// Carichiamo la lista delle camere per il dropdown
$camere_query = "SELECT ID_Camere, NomeNumero, PrezzoBaseNotte, CapienzaMax FROM camere ORDER BY NomeNumero ASC";
$camere_result = $conn->query($camere_query)->fetchAll();

// Carichiamo la lista dei servizi extra per il dropdown
$servizi_extra_query = "SELECT * FROM servizi_extra ORDER BY NomeServizio ASC";
$servizi_extra_result = $conn->query($servizi_extra_query)->fetchAll();

// Servizi extra pre-selezionati per ripopolamento in caso di errore
$js_servizi = "{}";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['servizi'])) {
    $pre_servizi = [];
    foreach ($_POST['servizi'] as $id => $dati) {
        $id = (int)$id;
        $quantita = (int)$dati['quantita'];
        if ($quantita <= 0) continue;
        
        foreach ($servizi_extra_result as $se) {
            if ($se['ID_Servizio'] === $id) {
                $pre_servizi[$id] = [
                    'nome' => $se['NomeServizio'],
                    'costo' => (float)$se['Costo'],
                    'unita' => $se['UnitàMisura'],
                    'quantita' => $quantita
                ];
                break;
            }
        }
    }
    $js_servizi = json_encode($pre_servizi);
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

// Valori pre-compilati da URL (se provenienti dal planner)
$preselected_room = isset($_GET['ID_Camera']) ? (int)$_GET['ID_Camera'] : 0;
$preselected_checkin = isset($_GET['DataCheckIn']) ? $_GET['DataCheckIn'] : date('Y-m-d');
$preselected_checkout = isset($_GET['DataCheckIn']) ? date('Y-m-d', strtotime('+1 day', strtotime($_GET['DataCheckIn']))) : date('Y-m-d', strtotime('+1 day'));

// Ospite pre-selezionato (se registrato di recente) o mantenuto dopo errore POST
$selected_guest = isset($_GET['new_guest_id']) ? (int)$_GET['new_guest_id'] : 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ID_Ospite'])) {
    $selected_guest = (int)$_POST['ID_Ospite'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_ospite = (int)$_POST['ID_Ospite'];
    $id_camera = (int)$_POST['ID_Camera'];
    $checkin = $_POST['DataCheckIn'];
    $checkout = $_POST['DataCheckOut'];
    $num_ospiti = (int)$_POST['NumeroOspiti'];
    $stato = $_POST['Stato'];
    $canale = $_POST['Canale'];
    $note = $_POST['NotePrenotazione'];
    $esente_tassa = isset($_POST['EsenteTassaSoggiorno']) ? 1 : 0;
    
    // Sconti e Codici Promozionali
    $sconto_valore = (float)($_POST['ScontoValore'] ?? 0.00);
    $sconto_tipo = $_POST['ScontoTipo'] ?? 'Fisso';
    $codice_promo = !empty($_POST['CodicePromo']) ? trim($_POST['CodicePromo']) : null;

    // Validazione base date
    if (strtotime($checkin) >= strtotime($checkout)) {
        $error = "La data di Check-out deve essere successiva a quella di Check-in.";
    } else {
        // === CONTROLLO DISPONIBILITÀ (REQUISITO 2.3) ===
        // Cerchiamo prenotazioni esistenti per la stessa camera che si sovrappongono e non siano Annullate
        $overlap_query = "
            SELECT COUNT(*) AS occupata 
            FROM prenotazioni 
            WHERE ID_Camera = :id_camera 
              AND Stato != 'Annullata'
              AND DataCheckIn < :checkout 
              AND DataCheckOut > :checkin
        ";
        $stmt_overlap = $conn->prepare($overlap_query);
        $stmt_overlap->execute([
            ':id_camera' => $id_camera,
            ':checkout' => $checkout,
            ':checkin' => $checkin
        ]);
        $overlap_data = $stmt_overlap->fetch();

        if ($overlap_data['occupata'] > 0) {
            $error = "Attenzione! La camera selezionata è già prenotata in questo periodo da un altro ospite.";
            // Mantieni i valori inseriti dall'utente in caso di errore
            $preselected_room = $id_camera;
            $preselected_checkin = $checkin;
            $preselected_checkout = $checkout;
        } else {
            // Nessuna sovrapposizione: procediamo con l'inserimento
            $query = "INSERT INTO prenotazioni 
            (ID_Ospite, ID_Camera, DataCheckIn, DataCheckOut, NumeroOspiti, Stato, Canale, NotePrenotazione, EsenteTassaSoggiorno, ScontoValore, ScontoTipo, CodicePromo)
            VALUES 
            (:id_ospite, :id_camera, :checkin, :checkout, :num_ospiti, :stato, :canale, :note, :esente_tassa, :sconto_valore, :sconto_tipo, :codice_promo)";

            $stmt_insert = $conn->prepare($query);
            try {
                $conn->beginTransaction();
                
                $stmt_insert->execute([
                    ':id_ospite' => $id_ospite,
                    ':id_camera' => $id_camera,
                    ':checkin' => $checkin,
                    ':checkout' => $checkout,
                    ':num_ospiti' => $num_ospiti,
                    ':stato' => $stato,
                    ':canale' => $canale,
                    ':note' => $note,
                    ':esente_tassa' => $esente_tassa,
                    ':sconto_valore' => $sconto_valore,
                    ':sconto_tipo' => $sconto_tipo,
                    ':codice_promo' => $codice_promo
                ]);
                
                $id_prenotazione = $conn->lastInsertId();
                
                // Inserimento servizi extra se presenti
                if (isset($_POST['servizi']) && is_array($_POST['servizi'])) {
                    $stmt_det = $conn->prepare("INSERT INTO dettagli_prenotazione (ID_Prenotazione, ID_Servizio, Quantità, PrezzoFinale) VALUES (?, ?, ?, ?)");
                    foreach ($_POST['servizi'] as $id_servizio => $dati) {
                        $id_servizio = (int)$id_servizio;
                        $quantita = (int)$dati['quantita'];
                        if ($quantita <= 0) continue;
                        
                        $stmt_cost = $conn->prepare("SELECT Costo FROM servizi_extra WHERE ID_Servizio = ?");
                        $stmt_cost->execute([$id_servizio]);
                        $res_cost = $stmt_cost->fetch();
                        if ($res_cost) {
                            $costo = $res_cost['Costo'];
                            $stmt_det->execute([$id_prenotazione, $id_servizio, $quantita, $costo]);
                        }
                    }
                }
                
                $conn->commit();
                
                header("Location: prenotazioni.php");
                exit;
            } catch (PDOException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                $error = "Errore durante l'inserimento della prenotazione: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Nuova Prenotazione</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h3 class="mb-0">Nuova Prenotazione</h3>
            <a href="prenotazioni.php" class="btn btn-sm btn-outline-secondary">&larr; Torna Indietro</a>
        </div>

        <div class="card-body">

            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius: 12px; font-weight: 500;">
                    <strong>✓</strong> <?= htmlspecialchars($_SESSION['success_message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php unset($_SESSION['success_message']); ?>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger font-semibold"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST" class="row g-3">

                <!-- Selezione Ospite -->
                <div class="col-md-6">
                    <label class="form-label">Seleziona Ospite</label>
                    <select name="ID_Ospite" class="form-select" required>
                        <option value="">-- Seleziona un Ospite registrato --</option>
                        <?php if ($ospiti_result && count($ospiti_result) > 0): ?>
                            <?php foreach ($ospiti_result as $o): ?>
                                <option value="<?= $o['ID_Ospite'] ?>" <?= ($selected_guest == $o['ID_Ospite']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($o['Cognome'] . ' ' . $o['Nome'] . ' ('. $o['Email'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    <div class="form-text">L'ospite non è in lista? <a href="inserisci_ospite.php?from=inserisci_prenotazione.php" class="text-accent-primary">Registralo qui</a> prima.</div>
                </div>

                <!-- Selezione Camera -->
                <div class="col-md-6">
                    <label class="form-label">Seleziona Camera</label>
                    <select name="ID_Camera" class="form-select" required>
                        <option value="">-- Seleziona una Camera --</option>
                        <?php if ($camere_result && count($camere_result) > 0): ?>
                            <?php foreach ($camere_result as $c): ?>
                                <option value="<?= $c['ID_Camere'] ?>" data-prezzo="<?= $c['PrezzoBaseNotte'] ?>" <?= ($c['ID_Camere'] == $preselected_room) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['NomeNumero'] . ' (max ' . $c['CapienzaMax'] . ' pers - ' . number_format($c['PrezzoBaseNotte'], 2, ',', '.') . ' €/notte)') ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <!-- Date -->
                <div class="col-md-4">
                    <label class="form-label">Data Check-In</label>
                    <input type="date" name="DataCheckIn" class="form-control" value="<?= htmlspecialchars($preselected_checkin) ?>" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Data Check-Out</label>
                    <input type="date" name="DataCheckOut" class="form-control" value="<?= htmlspecialchars($preselected_checkout) ?>" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Numero Ospiti</label>
                    <input type="number" name="NumeroOspiti" class="form-control" min="1" max="10" value="2" required>
                </div>

                <!-- Dettagli e Stato -->
                <div class="col-md-6">
                    <label class="form-label">Stato Prenotazione</label>
                    <select name="Stato" class="form-select" required>
                        <option value="Confermata">Confermata</option>
                        <option value="Check-In effettuato">Check-In effettuato</option>
                        <option value="Check-out effettuato">Check-out effettuato</option>
                        <option value="Annullata">Annullata</option>
                        <option value="No-show">No-show</option>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Canale di Prenotazione</label>
                    <select name="Canale" class="form-select" required>
                        <option value="Diretto">Diretto</option>
                        <option value="Booking">Booking</option>
                        <option value="Airbnb">Airbnb</option>
                        <option value="Expedia">Expedia</option>
                        <option value="Altro">Altro</option>
                    </select>
                </div>

                <div class="col-12">
                    <div class="form-check form-switch bg-light p-3 rounded-3 border">
                        <input class="form-check-input ms-0 me-2" type="checkbox" name="EsenteTassaSoggiorno" id="EsenteTassaSoggiorno" value="1">
                        <label class="form-check-label font-semibold text-dark" for="EsenteTassaSoggiorno">Esente Tassa di Soggiorno (es. minori di 10 anni, guide, disabili, residenti)</label>
                    </div>
                </div>

                <!-- Servizi Extra -->
                <div class="col-12 mt-3">
                    <hr>
                    <h5 class="mb-3 text-accent-primary">Servizi Extra Aggiuntivi</h5>
                    <div class="row g-2 align-items-end bg-light p-3 rounded-3 border">
                        <div class="col-md-6">
                            <label class="form-label">Seleziona Servizio Extra</label>
                            <select id="select-servizio" class="form-select">
                                <option value="">-- Scegli un servizio extra dal catalogo --</option>
                                <?php if (!empty($servizi_extra_result)): ?>
                                    <?php foreach ($servizi_extra_result as $se): ?>
                                        <option value="<?= $se['ID_Servizio'] ?>" data-nome="<?= htmlspecialchars($se['NomeServizio']) ?>" data-costo="<?= $se['Costo'] ?>" data-unita="<?= htmlspecialchars($se['UnitàMisura']) ?>">
                                            <?= htmlspecialchars($se['NomeServizio'] . ' (' . number_format($se['Costo'], 2, ',', '.') . ' € / ' . $se['UnitàMisura'] . ')') ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Quantità</label>
                            <input type="number" id="quantita-servizio" class="form-control" min="1" value="1">
                        </div>
                        <div class="col-md-3">
                            <button type="button" id="btn-aggiungi-servizio" class="btn btn-edit w-100">&#10010; Aggiungi Servizio</button>
                        </div>
                    </div>
                    
                    <div id="servizi-selezionati-container" class="d-flex flex-wrap gap-2 mt-3">
                        <!-- Badge dei servizi inseriti dinamicamente -->
                    </div>
                </div>

                <!-- Sconti e Codici Promozionali -->
                <div class="col-12 mt-3">
                    <hr>
                    <h5 class="mb-3 text-accent-primary">Sconti e Codici Promozionali</h5>
                    <div class="row g-3 bg-light p-3 rounded-3 border">
                        <div class="col-md-4">
                            <label class="form-label">Codice Promozionale</label>
                            <input type="text" name="CodicePromo" id="CodicePromo" class="form-control" placeholder="Es. PROMO2026" value="<?= htmlspecialchars($_POST['CodicePromo'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Tipo Sconto</label>
                            <select name="ScontoTipo" id="ScontoTipo" class="form-select">
                                <option value="Fisso" <?= (isset($_POST['ScontoTipo']) && $_POST['ScontoTipo'] === 'Fisso') ? 'selected' : '' ?>>Fisso (€)</option>
                                <option value="Percentuale" <?= (isset($_POST['ScontoTipo']) && $_POST['ScontoTipo'] === 'Percentuale') ? 'selected' : '' ?>>Percentuale (%)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Valore Sconto</label>
                            <input type="number" name="ScontoValore" id="ScontoValore" class="form-control" min="0" step="0.01" placeholder="0.00" value="<?= htmlspecialchars($_POST['ScontoValore'] ?? '0.00') ?>">
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <label class="form-label">Note / Richieste Particolari della Prenotazione</label>
                    <textarea name="NotePrenotazione" class="form-control" rows="3" placeholder="Aggiungi note della prenotazione..."><?= htmlspecialchars($_POST['NotePrenotazione'] ?? '') ?></textarea>
                </div>

                <!-- Riepilogo Preventivo Dinamico -->
                <div class="col-12 mt-4">
                    <div class="card bg-light border-accent-soft shadow-sm rounded-3">
                        <div class="card-body py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div>
                                <h6 class="text-uppercase text-soft mb-1" style="font-size:0.75rem; font-weight:700; letter-spacing:0.5px;">Riepilogo Preventivo</h6>
                                <div class="d-flex flex-wrap gap-4" style="font-size:0.85rem; font-weight:600;">
                                    <div>Stanza: <span id="summary-camera" class="text-accent-primary">0,00 €</span></div>
                                    <div>Servizi Extra: <span id="summary-servizi" class="text-accent-primary">0,00 €</span></div>
                                    <div id="summary-sconto-container" style="display: none;">Sconto: <span id="summary-sconto" class="text-danger">-0,00 €</span></div>
                                    <div>Tassa Soggiorno: <span id="summary-tassa" class="text-accent-primary">0,00 €</span></div>
                                </div>
                            </div>
                            <div class="text-end">
                                <div class="text-uppercase text-soft mb-0" style="font-size:0.7rem; font-weight:700;">Totale Stimato</div>
                                <div class="display-6 font-bold text-accent-primary" id="summary-totale" style="font-size:1.8rem;">0,00 €</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 d-flex justify-content-between mt-4">
                    <a href="prenotazioni.php" class="btn btn-secondary">Annulla</a>
                    <button type="submit" class="btn btn-insert">Conferma Prenotazione</button>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
(() => {
    'use strict'
    
    const selectServizio = document.getElementById('select-servizio');
    const inputQuantita = document.getElementById('quantita-servizio');
    const btnAggiungi = document.getElementById('btn-aggiungi-servizio');
    const container = document.getElementById('servizi-selezionati-container');
    
    let serviziSelezionati = <?= $js_servizi ?>;
    
    function updateTotals() {
        const selectCamera = document.querySelector('select[name="ID_Camera"]');
        const inputCheckIn = document.querySelector('input[name="DataCheckIn"]');
        const inputCheckOut = document.querySelector('input[name="DataCheckOut"]');
        const inputOspiti = document.querySelector('input[name="NumeroOspiti"]');
        const checkEsente = document.getElementById('EsenteTassaSoggiorno');
        
        let costoCamera = 0;
        let checkinVal = inputCheckIn ? inputCheckIn.value : '';
        let checkoutVal = inputCheckOut ? inputCheckOut.value : '';
        
        const selectedOption = selectCamera ? selectCamera.options[selectCamera.selectedIndex] : null;
        const basePrice = selectedOption ? parseFloat(selectedOption.getAttribute('data-prezzo')) : 0;
        
        let notti = 0;
        
        if (checkinVal && checkoutVal && basePrice > 0) {
            const dIn = new Date(checkinVal);
            const dOut = new Date(checkoutVal);
            
            if (dOut > dIn) {
                let tempDate = new Date(dIn);
                while (tempDate < dOut) {
                    let currentPrice = basePrice;
                    let month = tempDate.getMonth() + 1;
                    let dayOfWeek = tempDate.getDay();
                    
                    // Alta stagione: Giugno (6), Luglio (7), Agosto (8), Dicembre (12) -> +20%
                    if ([6, 7, 8, 12].includes(month)) {
                        currentPrice *= 1.20;
                    }
                    // Fine settimana: Venerdì (5) e Sabato (6) -> +15%
                    if ([5, 6].includes(dayOfWeek)) {
                        currentPrice *= 1.15;
                    }
                    
                    costoCamera += currentPrice;
                    notti++;
                    tempDate.setDate(tempDate.getDate() + 1);
                }
            }
        }
        
        // Costo Servizi Extra
        let costoServizi = 0;
        for (const [id, s] of Object.entries(serviziSelezionati)) {
            costoServizi += s.costo * s.quantita;
        }

        // Calcolo dello sconto (applicato a Stanza + Servizi)
        let sconto = 0;
        const scontoTipoEl = document.getElementById('ScontoTipo');
        const scontoValoreEl = document.getElementById('ScontoValore');
        const scontoTipo = scontoTipoEl ? scontoTipoEl.value : 'Fisso';
        const scontoValore = scontoValoreEl ? parseFloat(scontoValoreEl.value) || 0 : 0;

        if (scontoValore > 0) {
            const stayTotal = costoCamera + costoServizi;
            if (scontoTipo === 'Percentuale') {
                sconto = stayTotal * (scontoValore / 100);
            } else {
                sconto = scontoValore;
            }
            // Lo sconto non può superare il costo di stanza + servizi
            if (sconto > stayTotal) {
                sconto = stayTotal;
            }
        }
        
        // Tassa di Soggiorno
        let costoTassa = 0;
        const numOspiti = inputOspiti ? parseInt(inputOspiti.value) || 0 : 0;
        const esente = checkEsente ? checkEsente.checked : false;
        
        if (!esente && numOspiti > 0 && notti > 0) {
            costoTassa = notti * numOspiti * <?= $tassa_imposta ?>;
        }
        
        const totaleComplessivo = (costoCamera + costoServizi - sconto) + costoTassa;
        
        document.getElementById('summary-camera').textContent = costoCamera.toFixed(2).replace('.', ',') + ' €';
        document.getElementById('summary-servizi').textContent = costoServizi.toFixed(2).replace('.', ',') + ' €';
        
        const scontoContainer = document.getElementById('summary-sconto-container');
        if (sconto > 0) {
            document.getElementById('summary-sconto').textContent = '-' + sconto.toFixed(2).replace('.', ',') + ' €';
            scontoContainer.style.display = 'block';
        } else {
            scontoContainer.style.display = 'none';
        }

        document.getElementById('summary-tassa').textContent = costoTassa.toFixed(2).replace('.', ',') + ' €';
        document.getElementById('summary-totale').textContent = totaleComplessivo.toFixed(2).replace('.', ',') + ' €';
    }

    function renderServizi() {
        container.innerHTML = '';
        for (const [id, s] of Object.entries(serviziSelezionati)) {
            const total = (s.costo * s.quantita).toFixed(2).replace('.', ',');
            const chip = document.createElement('div');
            chip.className = 'd-flex align-items-center gap-2 rounded-3 px-3 py-2 border shadow-sm';
            chip.style.backgroundColor = 'var(--accent-soft)';
            chip.style.borderColor = 'rgba(225, 29, 72, 0.2)';
            chip.style.color = 'var(--text-main)';
            chip.style.fontSize = '0.85rem';
            chip.style.fontWeight = '600';
            chip.innerHTML = `
                <span>${s.nome} <strong class="text-accent-primary">x${s.quantita}</strong> <span class="text-soft">(${total} €)</span></span>
                <button type="button" class="btn-close" style="font-size:0.65rem; filter: brightness(0.2);" onclick="removeServizio(${id})"></button>
                <input type="hidden" name="servizi[${id}][quantita]" value="${s.quantita}">
            `;
            container.appendChild(chip);
        }
        updateTotals();
    }
    
    btnAggiungi.addEventListener('click', () => {
        const id = selectServizio.value;
        if (!id) return;
        
        const opt = selectServizio.options[selectServizio.selectedIndex];
        const nome = opt.getAttribute('data-nome');
        const costo = parseFloat(opt.getAttribute('data-costo'));
        const unita = opt.getAttribute('data-unita');
        const quantita = parseInt(inputQuantita.value) || 1;
        
        if (serviziSelezionati[id]) {
            serviziSelezionati[id].quantita += quantita;
        } else {
            serviziSelezionati[id] = { nome, costo, unita, quantita };
        }
        
        renderServizi();
        
        // Reset inputs
        selectServizio.value = '';
        inputQuantita.value = 1;
    });
    
    window.removeServizio = function(id) {
        delete serviziSelezionati[id];
        renderServizi();
    };

    // Aggiungiamo i listener sugli input del form
    const inputFields = [
        document.querySelector('select[name="ID_Camera"]'),
        document.querySelector('input[name="DataCheckIn"]'),
        document.querySelector('input[name="DataCheckOut"]'),
        document.querySelector('input[name="NumeroOspiti"]'),
        document.getElementById('EsenteTassaSoggiorno'),
        document.getElementById('ScontoTipo'),
        document.getElementById('ScontoValore')
    ];
    
    inputFields.forEach(el => {
        if (el) {
            el.addEventListener('change', updateTotals);
            el.addEventListener('input', updateTotals);
        }
    });
    
    // Primo render e calcolo iniziale in caso di ricaricamento pagina o valori precompilati
    renderServizi();
    updateTotals();
})();
</script>
</body>
</html>
