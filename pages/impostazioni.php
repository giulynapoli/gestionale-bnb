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

$config_file = '../config_impostazioni.json';
$success_msg = "";
$error_msg = "";

// Carichiamo le impostazioni correnti
if (file_exists($config_file)) {
    $settings = json_decode(file_get_contents($config_file), true);
} else {
    // Valori di backup di default
    $settings = [
        "bnb_name" => "GESTIONALE BNB",
        "bnb_email" => "info@gestionalebnb.it",
        "bnb_phone" => "+39 06 1234567",
        "bnb_address" => "Via dei Fiori 12, Roma",
        "checkin_time" => "14:00",
        "checkout_time" => "10:00",
        "tassa_soggiorno" => 2.00
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $settings['bnb_name'] = strip_tags($_POST['bnb_name']);
    $settings['bnb_email'] = filter_var($_POST['bnb_email'], FILTER_VALIDATE_EMAIL) ? $_POST['bnb_email'] : $settings['bnb_email'];
    $settings['bnb_phone'] = strip_tags($_POST['bnb_phone']);
    $settings['bnb_address'] = strip_tags($_POST['bnb_address']);
    $settings['checkin_time'] = strip_tags($_POST['checkin_time']);
    $settings['checkout_time'] = strip_tags($_POST['checkout_time']);
    $settings['tassa_soggiorno'] = (float)$_POST['tassa_soggiorno'];

    // Salviamo nel file JSON
    if (file_put_contents($config_file, json_encode($settings, JSON_PRETTY_PRINT))) {
        $success_msg = "Impostazioni aggiornate con successo!";
    } else {
        $error_msg = "Errore durante il salvataggio delle impostazioni.";
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Impostazioni B&B</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h3 class="mb-0">Impostazioni Struttura B&B</h3>
            <a href="../index.php" class="btn btn-edit btn-sm">Indietro alla Dashboard</a>
        </div>

        <div class="card-body">

            <?php if ($success_msg): ?>
                <div class="alert alert-success font-semibold"><?= $success_msg ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="alert alert-danger font-semibold"><?= $error_msg ?></div>
            <?php endif; ?>

            <form method="POST" class="row g-3">

                <h5 class="text-accent-primary mt-4 mb-2">Informazioni Generali</h5>
                
                <div class="col-md-6">
                    <label class="form-label">Nome del B&B (Brand)</label>
                    <input type="text" name="bnb_name" class="form-control" 
                           value="<?= htmlspecialchars($settings['bnb_name']) ?>" required>
                    <div class="form-text">Questo nome apparirà nella barra superiore del sito.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Indirizzo Fisico</label>
                    <input type="text" name="bnb_address" class="form-control" 
                           value="<?= htmlspecialchars($settings['bnb_address']) ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Email di Contatto</label>
                    <input type="email" name="bnb_email" class="form-control" 
                           value="<?= htmlspecialchars($settings['bnb_email']) ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Telefono di Contatto</label>
                    <input type="text" name="bnb_phone" class="form-control" 
                           value="<?= htmlspecialchars($settings['bnb_phone']) ?>" required>
                </div>

                <h5 class="text-accent-primary mt-5 mb-2">Policy e Tariffe di Legge</h5>

                <div class="col-md-4">
                    <label class="form-label">Orario Standard Check-In</label>
                    <input type="time" name="checkin_time" class="form-control" 
                           value="<?= htmlspecialchars($settings['checkin_time']) ?>" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Orario Standard Check-Out</label>
                    <input type="time" name="checkout_time" class="form-control" 
                           value="<?= htmlspecialchars($settings['checkout_time']) ?>" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Tassa di Soggiorno Comunale (€ a notte/persona)</label>
                    <input type="number" step="0.01" min="0" name="tassa_soggiorno" class="form-control" 
                           value="<?= htmlspecialchars($settings['tassa_soggiorno']) ?>" required>
                </div>

                <div class="col-12 d-flex justify-content-end mt-4">
                    <button type="submit" class="btn btn-insert">Salva Impostazioni</button>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
