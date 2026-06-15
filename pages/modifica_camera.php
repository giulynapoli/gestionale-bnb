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
    die("ID camera mancante.");
}

$id = (int)$_GET['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $NomeNumero = $_POST['NomeNumero'];
    $Tipologia = $_POST['Tipologia'];
    $CapienzaMax = (int)$_POST['CapienzaMax'];
    $PrezzoBaseNotte = (float)$_POST['PrezzoBaseNotte'];
    $Descrizione = $_POST['Descrizione'];
    $ServiziInclusi = $_POST['ServiziInclusi'];
    $StatoPulizia = $_POST['StatoPulizia'];

    // Recupera la foto attuale per preservarla o rimuoverla
    $queryFoto = "SELECT Foto FROM camere WHERE ID_Camere = :id";
    $stmtFoto = $conn->prepare($queryFoto);
    $stmtFoto->execute([':id' => $id]);
    $cameraFoto = $stmtFoto->fetch();
    $foto_filename = $cameraFoto['Foto'] ?? null;

    // Gestione caricamento nuova foto
    if (isset($_FILES['Foto']) && $_FILES['Foto']['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES['Foto']['tmp_name'];
        $file_name = $_FILES['Foto']['name'];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'])) {
            $nuova_foto = 'room_' . time() . '_' . uniqid() . '.' . $ext;
            $upload_dir = '../images/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            if (move_uploaded_file($file_tmp, $upload_dir . $nuova_foto)) {
                // Elimina la vecchia foto se esiste e non è una di quelle predefinite
                if ($foto_filename && file_exists($upload_dir . $foto_filename) && !in_array($foto_filename, ['room_rosa.png', 'room_azzurra.png', 'room_verde.png', 'room_suite.png'])) {
                    @unlink($upload_dir . $foto_filename);
                }
                $foto_filename = $nuova_foto;
            }
        } else {
            $error = "Formato immagine non supportato (solo JPG, JPEG, PNG, GIF, WEBP).";
        }
    }

    if (!isset($error)) {
        $queryUpdate = "
            UPDATE camere SET
                NomeNumero = :NomeNumero,
                Tipologia = :Tipologia,
                CapienzaMax = :CapienzaMax,
                PrezzoBaseNotte = :PrezzoBaseNotte,
                Descrizione = :Descrizione,
                ServiziInclusi = :ServiziInclusi,
                StatoPulizia = :StatoPulizia,
                Foto = :Foto
            WHERE ID_Camere = :id
        ";

        $stmt = $conn->prepare($queryUpdate);
        try {
            $stmt->execute([
                ':NomeNumero' => $NomeNumero,
                ':Tipologia' => $Tipologia,
                ':CapienzaMax' => $CapienzaMax,
                ':PrezzoBaseNotte' => $PrezzoBaseNotte,
                ':Descrizione' => $Descrizione,
                ':ServiziInclusi' => $ServiziInclusi,
                ':StatoPulizia' => $StatoPulizia,
                ':Foto' => $foto_filename,
                ':id' => $id
            ]);
            header("Location: camere.php");
            exit;
        } catch (PDOException $e) {
            $error = "Errore durante l'aggiornamento: " . $e->getMessage();
        }
    }
}

$query = "SELECT * FROM camere WHERE ID_Camere = :id";
$stmt = $conn->prepare($query);
$stmt->execute([':id' => $id]);
$camera = $stmt->fetch();

if (!$camera) {
    die("Camera non trovata.");
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Modifica Camera</title>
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
            <h3 class="mb-0">Modifica Camera</h3>
            <a href="camere.php" class="btn btn-sm btn-outline-dark">&larr; Torna Indietro</a>
        </div>

        <div class="card-body">

            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Nome o Numero Camera</label>
                    <input type="text" name="NomeNumero" class="form-control"
                           value="<?= htmlspecialchars($camera['NomeNumero']) ?>" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Tipologia</label>
                    <select name="Tipologia" class="form-select" required>
                        <option value="Singola" <?= $camera['Tipologia'] === 'Singola' ? 'selected' : '' ?>>Singola</option>
                        <option value="Doppia" <?= $camera['Tipologia'] === 'Doppia' ? 'selected' : '' ?>>Doppia</option>
                        <option value="Matrimoniale" <?= $camera['Tipologia'] === 'Matrimoniale' ? 'selected' : '' ?>>Matrimoniale</option>
                        <option value="Tripla" <?= $camera['Tipologia'] === 'Tripla' ? 'selected' : '' ?>>Tripla</option>
                        <option value="Suite" <?= $camera['Tipologia'] === 'Suite' ? 'selected' : '' ?>>Suite</option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Capienza Max Ospiti</label>
                    <input type="number" name="CapienzaMax" class="form-control" min="1" max="10"
                           value="<?= htmlspecialchars($camera['CapienzaMax']) ?>" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Prezzo Base a Notte (€)</label>
                    <input type="number" step="0.01" name="PrezzoBaseNotte" class="form-control"
                           value="<?= htmlspecialchars($camera['PrezzoBaseNotte']) ?>" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Stato Pulizia</label>
                    <select name="StatoPulizia" class="form-select" required>
                        <option value="Pulita" <?= $camera['StatoPulizia'] === 'Pulita' ? 'selected' : '' ?>>Pulita</option>
                        <option value="Da pulire" <?= $camera['StatoPulizia'] === 'Da pulire' ? 'selected' : '' ?>>Da pulire</option>
                        <option value="In manutenzione" <?= $camera['StatoPulizia'] === 'In manutenzione' ? 'selected' : '' ?>>In manutenzione</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Foto Camera</label>
                    <input type="file" name="Foto" class="form-control" accept="image/*">
                    <?php if (!empty($camera['Foto'])): ?>
                        <div class="mt-2 d-flex align-items-center gap-2">
                            <span class="text-soft" style="font-size: 0.8rem;">Foto attuale:</span>
                            <img src="/images/<?= htmlspecialchars($camera['Foto']) ?>" style="width: 60px; height: 40px; object-fit: cover; border-radius: 6px; border: 1px solid var(--border-soft);" alt="">
                        </div>
                    <?php endif; ?>
                </div>

                <div class="col-12">
                    <label class="form-label">Servizi Inclusi (separati da virgola)</label>
                    <input type="text" name="ServiziInclusi" class="form-control"
                           value="<?= htmlspecialchars($camera['ServiziInclusi']) ?>">
                </div>

                <div class="col-12">
                    <label class="form-label">Descrizione Camera</label>
                    <textarea name="Descrizione" class="form-control" rows="4"><?= htmlspecialchars($camera['Descrizione']) ?></textarea>
                </div>

                <div class="col-12 d-flex justify-content-between mt-4">
                    <a href="camere.php" class="btn btn-secondary">Annulla</a>
                    <button type="submit" class="btn btn-warning">Salva modifiche</button>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
