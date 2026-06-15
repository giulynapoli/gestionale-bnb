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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $Nome = $_POST['Nome'];
    $Cognome = $_POST['Cognome'];
    $Ruolo = $_POST['Ruolo'];
    $Telefono = $_POST['Telefono'];
    $Email = $_POST['Email'];
    $Stipendio = (float) $_POST['Stipendio'];
    $DataAssunzione = $_POST['DataAssunzione'];

    $query = "INSERT INTO personale 
    (Nome, Cognome, Ruolo, Telefono, Email, Stipendio, DataAssunzione)
    VALUES 
    (?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($query);
    
    try {
        if ($stmt->execute([$Nome, $Cognome, $Ruolo, $Telefono, $Email, $Stipendio, $DataAssunzione])) {
            header("Location: personale.php");
            exit;
        } else {
            $error = "Errore durante l'inserimento.";
        }
    } catch (PDOException $e) {
        $error = "Errore durante l'inserimento: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Aggiungi Dipendente</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h3 class="mb-0">Aggiungi Nuovo Dipendente</h3>
            <a href="personale.php" class="btn btn-sm btn-outline-secondary">&larr; Torna Indietro</a>
        </div>

        <div class="card-body">

            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST" class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Nome</label>
                    <input type="text" name="Nome" class="form-control" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Cognome</label>
                    <input type="text" name="Cognome" class="form-control" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Ruolo</label>
                    <select name="Ruolo" class="form-select" required>
                        <option value="Reception">Reception</option>
                        <option value="Housekeeping">Housekeeping</option>
                        <option value="Manager">Manager</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Stipendio mensile (€)</label>
                    <input type="number" step="0.01" name="Stipendio" class="form-control" placeholder="es. 1400.00" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Data di Assunzione</label>
                    <input type="date" name="DataAssunzione" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Telefono</label>
                    <input type="text" name="Telefono" class="form-control">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="Email" class="form-control">
                </div>

                <div class="col-12 d-flex justify-content-between mt-4">
                    <a href="personale.php" class="btn btn-secondary">Annulla</a>
                    <button type="submit" class="btn btn-insert">Aggiungi</button>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
