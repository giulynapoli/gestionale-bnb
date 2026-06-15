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

// Carichiamo i dettagli della prenotazione con PDO
$stmt_pren = $conn->prepare("
    SELECT p.*, o.Nome AS OspiteNome, o.Cognome AS OspiteCognome, c.NomeNumero AS CameraNome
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

// Gestione aggiunta servizio con PDO
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aggiungi_servizio'])) {
    $id_servizio = (int)$_POST['ID_Servizio'];
    $quantita = (int)$_POST['Quantità'];

    // Recuperiamo il prezzo corrente del servizio extra
    $stmt_serv = $conn->prepare("SELECT Costo FROM servizi_extra WHERE ID_Servizio = ?");
    $stmt_serv->execute([$id_servizio]);
    $res_serv = $stmt_serv->fetch();
    if ($res_serv) {
        $costo = $res_serv['Costo'];

        // Inseriamo il record nei dettagli con Prepared Statement
        $stmt_insert = $conn->prepare("INSERT INTO dettagli_prenotazione (ID_Prenotazione, ID_Servizio, Quantità, PrezzoFinale)
                         VALUES (?, ?, ?, ?)");
        $stmt_insert->execute([$id_prenotazione, $id_servizio, $quantita, $costo]);
        header("Location: servizi_prenotazione.php?id=$id_prenotazione");
        exit;
    }
}

// Gestione rimozione servizio con PDO
if (isset($_GET['rimuovi_dettaglio'])) {
    $id_dettaglio = (int)$_GET['rimuovi_dettaglio'];
    $stmt_del = $conn->prepare("DELETE FROM dettagli_prenotazione WHERE ID_Dettaglio = ? AND ID_Prenotazione = ?");
    $stmt_del->execute([$id_dettaglio, $id_prenotazione]);
    header("Location: servizi_prenotazione.php?id=$id_prenotazione");
    exit;
}

// Carichiamo la lista dei servizi extra attivi per questa prenotazione con PDO
$servizi_attivi_query = "
    SELECT dp.*, se.NomeServizio, se.UnitàMisura
    FROM dettagli_prenotazione dp
    JOIN servizi_extra se ON dp.ID_Servizio = se.ID_Servizio
    WHERE dp.ID_Prenotazione = ?
";
$stmt_attivi = $conn->prepare($servizi_attivi_query);
$stmt_attivi->execute([$id_prenotazione]);
$servizi_attivi = $stmt_attivi->fetchAll();

// Carichiamo tutti i servizi extra disponibili nel catalogo per il dropdown con PDO
$servizi_disponibili = $conn->query("SELECT * FROM servizi_extra ORDER BY NomeServizio ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Servizi Prenotazione</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <!-- Card Dettaglio Prenotazione -->
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Gestione Servizi Aggiuntivi - Prenotazione #<?= $id_prenotazione ?></h5>
            <a href="prenotazioni.php" class="btn btn-edit btn-sm">Indietro a Prenotazioni</a>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4">
                    <label class="form-label text-uppercase" style="font-size:0.75rem;">Ospite</label>
                    <p class="font-bold mb-0"><?= htmlspecialchars($pren['OspiteCognome'] . ' ' . $pren['OspiteNome']) ?></p>
                </div>
                <div class="col-md-4">
                    <label class="form-label text-uppercase" style="font-size:0.75rem;">Camera</label>
                    <p class="font-bold text-accent-primary mb-0"><?= htmlspecialchars($pren['CameraNome']) ?></p>
                </div>
                <div class="col-md-4">
                    <label class="form-label text-uppercase" style="font-size:0.75rem;">Periodo Soggiorno</label>
                    <p class="font-bold mb-0">
                        <?= date('d/m/Y', strtotime($pren['DataCheckIn'])) ?> ➔ <?= date('d/m/Y', strtotime($pren['DataCheckOut'])) ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista Servizi Inclusi nella Prenotazione -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Servizi Extra Addebitati</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Servizio</th>
                            <th>Costo Unitario</th>
                            <th>Quantità</th>
                            <th>Tipo Addebito</th>
                            <th>Totale Servizio</th>
                            <th class="actions">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $somma_servizi = 0;
                        if (!empty($servizi_attivi)): 
                            foreach ($servizi_attivi as $row): 
                                $subtotale = $row['PrezzoFinale'] * $row['Quantità'];
                                $somma_servizi += $subtotale;
                        ?>
                             <tr>
                                 <td class="font-semibold"><?= htmlspecialchars($row['NomeServizio']) ?></td>
                                 <td><?= number_format($row['PrezzoFinale'], 2, ',', '.') ?> €</td>
                                 <td>× <?= htmlspecialchars($row['Quantità']) ?></td>
                                 <td><span class="badge bg-secondary"><?= htmlspecialchars($row['UnitàMisura']) ?></span></td>
                                 <td class="font-bold"><?= number_format($subtotale, 2, ',', '.') ?> €</td>
                                 <td class="actions">
                                     <a href="?id=<?= $id_prenotazione ?>&rimuovi_dettaglio=<?= $row['ID_Dettaglio'] ?>" class="btn btn-delete btn-sm" title="Rimuovi addebito" onclick="return confirm('Sei sicura di voler rimuovere questo servizio?');">
                                         🗑 Rimuovi
                                     </a>
                                 </td>
                             </tr>
                        <?php 
                            endforeach; 
                        else:
                        ?>
                             <tr>
                                 <td colspan="6" class="text-center text-soft">Nessun servizio aggiuntivo addebitato a questa prenotazione.</td>
                             </tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if ($somma_servizi > 0): ?>
                        <tfoot>
                            <tr class="table-active">
                                <td colspan="4" class="text-end font-bold">Totale Servizi Aggiuntivi:</td>
                                <td colspan="2" class="font-bold text-accent-primary" style="font-size:1.1rem;"><?= number_format($somma_servizi, 2, ',', '.') ?> €</td>
                            </tr>
                        </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>

    <!-- Modulo Aggiungi Servizio -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Addebita un nuovo Servizio Extra</h5>
        </div>
        <div class="card-body">
            <form method="POST" class="row g-3 align-items-end">
                <input type="hidden" name="aggiungi_servizio" value="1">
                
                <div class="col-md-6">
                    <label class="form-label">Seleziona Servizio</label>
                    <select name="ID_Servizio" class="form-select" required>
                        <option value="">-- Scegli un servizio extra dal catalogo --</option>
                        <?php if (!empty($servizi_disponibili)): ?>
                            <?php foreach ($servizi_disponibili as $s): ?>
                                <option value="<?= $s['ID_Servizio'] ?>">
                                    <?= htmlspecialchars($s['NomeServizio'] . ' (' . number_format($s['Costo'], 2, ',', '.') . ' € ' . $s['UnitàMisura'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Quantità</label>
                    <input type="number" name="Quantità" class="form-control" min="1" value="1" required>
                </div>

                <div class="col-md-3">
                    <button type="submit" class="btn btn-insert w-100">&#10010; Addebita Servizio</button>
                </div>
            </form>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
