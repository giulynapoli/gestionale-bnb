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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $NomeNumero = $_POST['NomeNumero'];
    $Tipologia = $_POST['Tipologia'];
    $CapienzaMax = (int)$_POST['CapienzaMax'];
    $PrezzoBaseNotte = (float)$_POST['PrezzoBaseNotte'];
    $Descrizione = $_POST['Descrizione'];
    $ServiziInclusi = $_POST['ServiziInclusi'];
    $StatoPulizia = $_POST['StatoPulizia'];

    // Gestione caricamento foto
    $foto_filename = null;
    if (isset($_FILES['Foto']) && $_FILES['Foto']['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES['Foto']['tmp_name'];
        $file_name = $_FILES['Foto']['name'];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'])) {
            $foto_filename = 'room_' . time() . '_' . uniqid() . '.' . $ext;
            $upload_dir = '../images/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            move_uploaded_file($file_tmp, $upload_dir . $foto_filename);
        } else {
            $error = "Formato immagine non supportato (solo JPG, JPEG, PNG, GIF, WEBP).";
        }
    }

    if (!isset($error)) {
        $query = "INSERT INTO camere 
        (NomeNumero, Tipologia, CapienzaMax, PrezzoBaseNotte, Descrizione, ServiziInclusi, StatoPulizia, Foto)
        VALUES 
        (:NomeNumero, :Tipologia, :CapienzaMax, :PrezzoBaseNotte, :Descrizione, :ServiziInclusi, :StatoPulizia, :Foto)";

        $stmt = $conn->prepare($query);
        try {
            $stmt->execute([
                ':NomeNumero' => $NomeNumero,
                ':Tipologia' => $Tipologia,
                ':CapienzaMax' => $CapienzaMax,
                ':PrezzoBaseNotte' => $PrezzoBaseNotte,
                ':Descrizione' => $Descrizione,
                ':ServiziInclusi' => $ServiziInclusi,
                ':StatoPulizia' => $StatoPulizia,
                ':Foto' => $foto_filename
            ]);
            header("Location: camere.php");
            exit;
        } catch (PDOException $e) {
            $error = "Errore durante l'inserimento: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Aggiungi Camera</title>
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
            <h3 class="mb-0">Aggiungi Nuova Camera</h3>
            <a href="camere.php" class="btn btn-sm btn-outline-secondary">&larr; Torna Indietro</a>
        </div>

        <div class="card-body">

            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Nome o Numero Camera</label>
                    <input type="text" name="NomeNumero" class="form-control" placeholder="es. Camera 103 - Suite dei Fiori" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Tipologia</label>
                    <select name="Tipologia" class="form-select" required>
                        <option value="Singola">Singola</option>
                        <option value="Doppia">Doppia</option>
                        <option value="Matrimoniale">Matrimoniale</option>
                        <option value="Tripla">Tripla</option>
                        <option value="Suite">Suite</option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Capienza Max Ospiti</label>
                    <input type="number" name="CapienzaMax" class="form-control" min="1" max="10" value="2" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Prezzo Base a Notte (€)</label>
                    <input type="number" step="0.01" name="PrezzoBaseNotte" class="form-control" placeholder="es. 75.00" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Stato Pulizia</label>
                    <select name="StatoPulizia" class="form-select" required>
                        <option value="Pulita">Pulita</option>
                        <option value="Da pulire">Da pulire</option>
                        <option value="In manutenzione">In manutenzione</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Foto Camera</label>
                    <input type="file" name="Foto" class="form-control" accept="image/*">
                </div>

                <div class="col-12">
                    <label class="form-label">Servizi Inclusi (separati da virgola)</label>
                    <input type="text" name="ServiziInclusi" class="form-control" placeholder="es. Wi-Fi, Aria condizionata, TV, Mini-frigo, Bagno privato">
                </div>

                <div class="col-12">
                    <label class="form-label">Descrizione Camera</label>
                    <textarea name="Descrizione" class="form-control" rows="4" placeholder="Inserisci una breve descrizione dei comfort della camera..."></textarea>
                </div>

                <div class="col-12 d-flex justify-content-between mt-4">
                    <a href="camere.php" class="btn btn-secondary">Annulla</a>
                    <button type="submit" class="btn btn-insert">Aggiungi Camera</button>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
