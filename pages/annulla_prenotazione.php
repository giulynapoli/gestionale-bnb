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

$id = (int)$_GET['id'];
$error = "";

// Carichiamo i dettagli della prenotazione, ospite e camera con PDO
$stmt = $conn->prepare("
    SELECT p.*, o.Nome, o.Cognome, o.Email, c.NomeNumero AS CameraNome, c.PrezzoBaseNotte
    FROM prenotazioni p
    JOIN ospiti o ON p.ID_Ospite = o.ID_Ospite
    JOIN camere c ON p.ID_Camera = c.ID_Camere
    WHERE p.ID_Prenotazione = ?
");
$stmt->execute([$id]);
$prenotazione = $stmt->fetch();

if (!$prenotazione) {
    die("Prenotazione non trovata.");
}

if ($prenotazione['Stato'] === 'Annullata') {
    header("Location: prenotazioni.php");
    exit;
}

// Calcoliamo la caparra totale pagata per questa prenotazione
$stmt_caparra = $conn->prepare("
    SELECT COALESCE(SUM(Importo), 0) AS CaparraTotale 
    FROM `cassa/pagamenti` 
    WHERE ID_Prenotazione = ? AND Tipo = 'Caparra'
");
$stmt_caparra->execute([$id]);
$caparra_totale = (float)$stmt_caparra->fetch()['CaparraTotale'];

// Calcolo giorni rimanenti al check-in
$oggi = new DateTime();
$checkin_date = new DateTime($prenotazione['DataCheckIn']);
$diff = $oggi->diff($checkin_date);
$giorni_rimanenti = (int)$diff->format('%r%a');

// Politica di cancellazione
// Oltre 14 giorni: Cancellazione gratuita (Penale: 0)
// Da 7 a 14 giorni: Penale del 50% della caparra
// Meno di 7 giorni o No-show: Penale del 100% della caparra
$penale_suggerita = 0.00;
$categoria_cancellazione = "";
$colore_alert = "alert-info";

if ($giorni_rimanenti > 14) {
    $penale_suggerita = 0.00;
    $categoria_cancellazione = "Cancellazione Gratuita (Check-in tra $giorni_rimanenti giorni)";
    $colore_alert = "alert-success";
} elseif ($giorni_rimanenti >= 7 && $giorni_rimanenti <= 14) {
    $penale_suggerita = round($caparra_totale * 0.50, 2);
    $categoria_cancellazione = "Cancellazione Tardiva (Check-in tra $giorni_rimanenti giorni - Penale consigliata 50% caparra)";
    $colore_alert = "alert-warning";
} else {
    $penale_suggerita = $caparra_totale;
    $giorni_testo = $giorni_rimanenti < 0 ? "passato" : "tra $giorni_rimanenti giorni";
    $categoria_cancellazione = "Cancellazione Last-Minute / Mancato arrivo (Check-in $giorni_testo - Penale consigliata 100% caparra)";
    $colore_alert = "alert-danger";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $motivo_principale = $_POST['motivo_principale'];
    $motivo_dettaglio = trim($_POST['motivo_dettaglio']);
    $penale_applicata = (float)$_POST['penale_applicata'];
    $registra_rimborso = isset($_POST['registra_rimborso']) ? 1 : 0;
    
    $motivo_finale = $motivo_principale;
    if ($motivo_principale === 'Altro' && !empty($motivo_dettaglio)) {
        $motivo_finale = $motivo_dettaglio;
    } elseif (!empty($motivo_dettaglio)) {
        $motivo_finale = $motivo_principale . ": " . $motivo_dettaglio;
    }
    
    try {
        $conn->beginTransaction();
        
        // 1. Aggiorniamo la prenotazione
        $stmt_update = $conn->prepare("
            UPDATE prenotazioni SET 
                Stato = 'Annullata',
                MotivoCancellazione = ?,
                PenaleCancellazione = ?
            WHERE ID_Prenotazione = ?
        ");
        $stmt_update->execute([$motivo_finale, $penale_applicata, $id]);
        
        // 2. Se richiesto e la caparra è maggiore della penale, registriamo un Rimborso per la differenza
        if ($registra_rimborso && $caparra_totale > $penale_applicata) {
            $differenza_rimborso = $caparra_totale - $penale_applicata;
            $stmt_refund = $conn->prepare("
                INSERT INTO `cassa/pagamenti` (ID_Prenotazione, Tipo, Importo, MetodoPagamento) 
                VALUES (?, 'Rimborso', ?, 'Bonifico')
            ");
            $stmt_refund->execute([$id, $differenza_rimborso]);
        }
        
        $conn->commit();
        header("Location: prenotazioni.php");
        exit;
    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $error = "Errore durante l'annullamento della prenotazione: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Annulla Prenotazione #<?= $id ?></title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <div class="card border-danger mb-4">
        <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
            <h3 class="mb-0" style="font-size: 1.4rem; font-weight: 700;">Annulla Prenotazione #<?= $id ?></h3>
            <a href="prenotazioni.php" class="btn btn-sm btn-outline-light">&larr; Torna Indietro</a>
        </div>

        <div class="card-body">

            <?php if ($error): ?>
                <div class="alert alert-danger font-semibold"><?= $error ?></div>
            <?php endif; ?>

            <!-- Riepilogo Dettagli Prenotazione -->
            <div class="row mb-4 p-3 bg-light rounded-3 border">
                <h5 class="text-accent-primary mb-3">Riepilogo Prenotazione</h5>
                <div class="col-md-6 mb-2">
                    <strong>Ospite:</strong> <?= htmlspecialchars($prenotazione['Cognome'] . ' ' . $prenotazione['Nome'] . ' (' . $prenotazione['Email'] . ')') ?>
                </div>
                <div class="col-md-6 mb-2">
                    <strong>Camera:</strong> <?= htmlspecialchars($prenotazione['CameraNome']) ?>
                </div>
                <div class="col-md-6 mb-2">
                    <strong>Periodo:</strong> <?= date('d/m/Y', strtotime($prenotazione['DataCheckIn'])) ?> &rarr; <?= date('d/m/Y', strtotime($prenotazione['DataCheckOut'])) ?>
                </div>
                <div class="col-md-6 mb-2">
                    <strong>Caparra Versata:</strong> <span class="badge bg-secondary font-bold" style="font-size:0.95rem;"><?= number_format($caparra_totale, 2, ',', '.') ?> €</span>
                </div>
            </div>

            <!-- Avviso Politica di Cancellazione -->
            <div class="alert <?= $colore_alert ?> rounded-3 border p-3 d-flex flex-column gap-1 mb-4">
                <div class="font-bold d-flex align-items-center gap-2" style="font-size: 1.05rem;">
                    <span>ℹ️ Policy Guideline:</span> 
                    <strong><?= htmlspecialchars($categoria_cancellazione) ?></strong>
                </div>
                <div class="text-dark" style="font-size: 0.9rem;">
                    Regola B&B: Cancellazione gratuita fino a 14 giorni prima del check-in. Penale del 50% tra 7 e 14 giorni. Penale del 100% della caparra se inferiore a 7 giorni.
                </div>
            </div>

            <form method="POST" class="row g-3">

                <!-- Motivo principale dell'annullamento -->
                <div class="col-md-6">
                    <label class="form-label">Motivo dell'Annullamento</label>
                    <select name="motivo_principale" id="motivo_principale" class="form-select" required>
                        <option value="Richiesta dell'ospite">Richiesta dell'ospite</option>
                        <option value="Mancato arrivo (No-show)">Mancato arrivo (No-show)</option>
                        <option value="Mancato pagamento caparra">Mancato pagamento caparra</option>
                        <option value="Problemi di salute dell'ospite">Problemi di salute dell'ospite</option>
                        <option value="Forza maggiore">Forza maggiore</option>
                        <option value="Altro">Altro (specifica sotto)</option>
                    </select>
                </div>

                <!-- Penale Applicata -->
                <div class="col-md-6">
                    <label class="form-label">Penale da Applicare (€)</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0">€</span>
                        <input type="number" step="0.01" min="0" max="<?= max($caparra_totale, 10000.00) ?>" name="penale_applicata" id="penale_applicata" class="form-control border-start-0" value="<?= number_format($penale_suggerita, 2, '.', '') ?>" required>
                    </div>
                    <div class="form-text text-soft">Penale consigliata basata sulla policy: <strong class="text-accent-primary"><?= number_format($penale_suggerita, 2, ',', '.') ?> €</strong>.</div>
                </div>

                <!-- Note / Dettaglio motivo -->
                <div class="col-12">
                    <label class="form-label">Note aggiuntive / Dettagli motivo</label>
                    <textarea name="motivo_dettaglio" id="motivo_dettaglio" class="form-control" rows="2" placeholder="Facoltativo, inserisci dettagli o il motivo personalizzato..."></textarea>
                </div>

                <!-- Gestione rimborso caparra -->
                <?php if ($caparra_totale > 0): ?>
                <div class="col-12" id="box-rimborso">
                    <div class="form-check form-switch bg-light p-3 rounded-3 border">
                        <input class="form-check-input ms-0 me-2" type="checkbox" name="registra_rimborso" id="registra_rimborso" value="1" checked>
                        <label class="form-check-label font-semibold text-dark" for="registra_rimborso" id="label-rimborso">
                            Registra rimborso parziale di <strong class="text-success" id="valore-rimborso"><?= number_format($caparra_totale - $penale_suggerita, 2, ',', '.') ?> €</strong> in cassa
                        </label>
                    </div>
                    <div class="form-text text-soft">La differenza tra la caparra versata ed la penale applicata verrà registrata automaticamente come Rimborso.</div>
                </div>
                <?php endif; ?>

                <div class="col-12 d-flex justify-content-between align-items-center mt-4">
                    <a href="prenotazioni.php" class="btn btn-secondary">Annulla</a>
                    <div class="text-end">
                        <small class="text-soft me-3">Hai inserito la prenotazione per errore? <a href="elimina_prenotazione.php?id=<?= $id ?>&force=1" class="text-danger font-semibold" onclick="return confirm('Sei sicura di voler eliminare fisicamente questa prenotazione? Tutti i pagamenti e i dettagli associati verranno rimossi per sempre.');">Elimina Definitivamente</a></small>
                        <button type="submit" class="btn btn-danger font-semibold">Conferma Annullamento Prenotazione</button>
                    </div>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($caparra_totale > 0): ?>
<script>
(() => {
    'use strict';
    
    const caparraTotal = <?= $caparra_totale ?>;
    const penaleInput = document.getElementById('penale_applicata');
    const boxRimborso = document.getElementById('box-rimborso');
    const labelRimborso = document.getElementById('label-rimborso');
    const valoreRimborso = document.getElementById('valore-rimborso');
    const checkRimborso = document.getElementById('registra_rimborso');
    
    function checkRefund() {
        const penaleVal = parseFloat(penaleInput.value) || 0;
        if (penaleVal < caparraTotal) {
            boxRimborso.style.display = 'block';
            const rimborso = caparraTotal - penaleVal;
            valoreRimborso.textContent = rimborso.toFixed(2).replace('.', ',') + ' €';
            checkRimborso.disabled = false;
        } else {
            boxRimborso.style.display = 'none';
            checkRimborso.disabled = true;
            checkRimborso.checked = false;
        }
    }
    
    penaleInput.addEventListener('input', checkRefund);
    penaleInput.addEventListener('change', checkRefund);
    checkRefund();
})();
</script>
<?php endif; ?>
</body>
</html>
