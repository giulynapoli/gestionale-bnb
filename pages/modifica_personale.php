<?php
include '../config.php';
session_start();
if (!isset($_SESSION['logged_in'])) {
    header("Location: ../login.php");
    exit;
}
if ($_SESSION['ruolo'] !== 'Manager') {
    header("Location: ../index.php?error=accesso_negato");
    exit;
}

if (!isset($_GET['id'])) {
    die("ID dipendente mancante.");
}

$id = (int) $_GET['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $Nome = $_POST['Nome'];
    $Cognome = $_POST['Cognome'];
    $Ruolo = $_POST['Ruolo'];
    $Telefono = $_POST['Telefono'];
    $Email = $_POST['Email'];
    $Stipendio = (float) $_POST['Stipendio'];
    $DataAssunzione = $_POST['DataAssunzione'];

    $queryUpdate = "
        UPDATE personale SET
            Nome = ?,
            Cognome = ?,
            Ruolo = ?,
            Telefono = ?,
            Email = ?,
            Stipendio = ?,
            DataAssunzione = ?
        WHERE ID_Personale = ?
    ";

    $stmt_update = $conn->prepare($queryUpdate);
    
    try {
        if ($stmt_update->execute([$Nome, $Cognome, $Ruolo, $Telefono, $Email, $Stipendio, $DataAssunzione, $id])) {
            header("Location: personale.php");
            exit;
        } else {
            $error = "Errore durante l'aggiornamento.";
        }
    } catch (PDOException $e) {
        $error = "Errore durante l'aggiornamento: " . $e->getMessage();
    }
}

$stmt = $conn->prepare("SELECT * FROM personale WHERE ID_Personale = ?");
$stmt->execute([$id]);
$dipendente = $stmt->fetch();

if (!$dipendente) {
    die("Dipendente non trovato.");
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Modifica Dipendente</title>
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
            <h3 class="mb-0">Modifica Dipendente</h3>
            <a href="personale.php" class="btn btn-sm btn-outline-dark">&larr; Torna Indietro</a>
        </div>

        <div class="card-body">

            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST" class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Nome</label>
                    <input type="text" name="Nome" class="form-control"
                           value="<?= htmlspecialchars($dipendente['Nome']) ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Cognome</label>
                    <input type="text" name="Cognome" class="form-control"
                           value="<?= htmlspecialchars($dipendente['Cognome']) ?>" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Ruolo</label>
                    <select name="Ruolo" class="form-select" required>
                        <option value="Reception" <?= $dipendente['Ruolo'] === 'Reception' ? 'selected' : '' ?>>Reception</option>
                        <option value="Housekeeping" <?= $dipendente['Ruolo'] === 'Housekeeping' ? 'selected' : '' ?>>Housekeeping</option>
                        <option value="Manager" <?= $dipendente['Ruolo'] === 'Manager' ? 'selected' : '' ?>>Manager</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Stipendio mensile (€)</label>
                    <input type="number" step="0.01" name="Stipendio" class="form-control"
                           value="<?= htmlspecialchars($dipendente['Stipendio']) ?>" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Data di Assunzione</label>
                    <input type="date" name="DataAssunzione" class="form-control"
                           value="<?= htmlspecialchars($dipendente['DataAssunzione']) ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Telefono</label>
                    <input type="text" name="Telefono" class="form-control"
                           value="<?= htmlspecialchars($dipendente['Telefono']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="Email" class="form-control"
                           value="<?= htmlspecialchars($dipendente['Email']) ?>">
                </div>

                <div class="col-12 d-flex justify-content-between mt-4">
                    <a href="personale.php" class="btn btn-secondary">Annulla</a>
                    <button type="submit" class="btn btn-warning">Salva modifiche</button>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
