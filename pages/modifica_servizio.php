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
    die("ID servizio mancante.");
}

$id = (int)$_GET['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $NomeServizio = $_POST['NomeServizio'];
    $Descrizione = $_POST['Descrizione'];
    $Costo = (float)$_POST['Costo'];
    $UnitàMisura = $_POST['UnitàMisura'];

    $queryUpdate = "
        UPDATE servizi_extra SET
            NomeServizio = ?,
            Descrizione = ?,
            Costo = ?,
            UnitàMisura = ?
        WHERE ID_Servizio = ?
    ";

    $stmt_update = $conn->prepare($queryUpdate);
    
    try {
        if ($stmt_update->execute([$NomeServizio, $Descrizione, $Costo, $UnitàMisura, $id])) {
            header("Location: servizi_extra.php");
            exit;
        } else {
            $error = "Errore durante l'aggiornamento.";
        }
    } catch (PDOException $e) {
        $error = "Errore durante l'aggiornamento: " . $e->getMessage();
    }
}

$stmt = $conn->prepare("SELECT * FROM servizi_extra WHERE ID_Servizio = ?");
$stmt->execute([$id]);
$servizio = $stmt->fetch();

if (!$servizio) {
    die("Servizio non trovato.");
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Modifica Servizio Extra</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <div class="card mb-4">
        <div class="card-header bg-warning text-dark d-flex justify-content-between align-items-center">
            <h3 class="mb-0">Modifica Servizio Extra</h3>
            <a href="servizi_extra.php" class="btn btn-sm btn-outline-dark">&larr; Torna Indietro</a>
        </div>

        <div class="card-body">

            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST" class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Nome Servizio</label>
                    <input type="text" name="NomeServizio" class="form-control"
                           value="<?= htmlspecialchars($servizio['NomeServizio']) ?>" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Costo (€)</label>
                    <input type="number" step="0.01" name="Costo" class="form-control"
                           value="<?= htmlspecialchars($servizio['Costo']) ?>" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Unità di Misura (Tipo Addebito)</label>
                    <select name="UnitàMisura" class="form-select" required>
                        <option value="a notte" <?= $servizio['UnitàMisura'] === 'a notte' ? 'selected' : '' ?>>a notte</option>
                        <option value="a persona" <?= $servizio['UnitàMisura'] === 'a persona' ? 'selected' : '' ?>>a persona</option>
                        <option value="una tantum" <?= $servizio['UnitàMisura'] === 'una tantum' ? 'selected' : '' ?>>una tantum</option>
                    </select>
                </div>

                <div class="col-12">
                    <label class="form-label">Descrizione Servizio</label>
                    <textarea name="Descrizione" class="form-control" rows="4"><?= htmlspecialchars($servizio['Descrizione']) ?></textarea>
                </div>

                <div class="col-12 d-flex justify-content-between mt-4">
                    <a href="servizi_extra.php" class="btn btn-secondary">Annulla</a>
                    <button type="submit" class="btn btn-warning">Salva modifiche</button>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
