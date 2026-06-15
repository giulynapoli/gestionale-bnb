<?php
include '../config.php';
session_start();
if (!isset($_SESSION['logged_in'])) {
    header("Location: ../login.php");
    exit;
}

$username = $_SESSION['username'];
$success_msg = "";
$error_msg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old_pass = $_POST['old_password'];
    $new_pass = $_POST['new_password'];
    $confirm_pass = $_POST['confirm_password'];

    if (empty($old_pass) || empty($new_pass) || empty($confirm_pass)) {
        $error_msg = "Tutti i campi sono obbligatori.";
    } elseif ($new_pass !== $confirm_pass) {
        $error_msg = "La nuova password e la password di conferma non coincidono.";
    } else {
        // Recuperiamo la password corrente dal database per verificare con PDO
        $stmt_user = $conn->prepare("SELECT * FROM utenti WHERE username = ?");
        $stmt_user->execute([$username]);
        $user_data = $stmt_user->fetch();
        
        if ($user_data) {
            // Verifichiamo la vecchia password hashata in SHA-256
            if (hash('sha256', $old_pass) === $user_data['password']) {
                // Aggiorniamo la password con Prepared Statement
                $new_hash = hash('sha256', $new_pass);
                $stmt_update = $conn->prepare("UPDATE utenti SET password = ? WHERE username = ?");
                
                try {
                    if ($stmt_update->execute([$new_hash, $username])) {
                        $success_msg = "Password aggiornata con successo!";
                    } else {
                        $error_msg = "Errore durante l'aggiornamento della password.";
                    }
                } catch (PDOException $e) {
                    $error_msg = "Errore durante l'aggiornamento: " . $e->getMessage();
                }
            } else {
                $error_msg = "La vecchia password inserita non è corretta.";
            }
        } else {
            $error_msg = "Errore durante il recupero dei dati utente.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Profilo Utente</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4" style="max-width: 600px;">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="mb-0 font-bold text-accent-primary">Mio Profilo</h4>
        <a href="../index.php" class="btn btn-edit btn-sm">Indietro alla Dashboard</a>
    </div>

    <!-- Info Profilo -->
    <div class="card mb-4">
        <div class="card-header bg-dark text-white text-center">
            <h5 class="mb-0">Profilo Utente</h5>
        </div>
        <div class="card-body text-center">
            <div class="d-inline-flex align-items-center justify-content-center bg-accent-soft text-accent-primary mb-3" style="width: 80px; height: 80px; border-radius: 50%; font-size: 2.5rem;">
                👤
            </div>
            <h4><?= htmlspecialchars($username) ?></h4>
            <span class="badge bg-success mb-2"><?= htmlspecialchars($_SESSION['ruolo']) ?></span>
            <p class="text-soft mb-0" style="font-size:0.9rem;">
                <?php
                if ($_SESSION['ruolo'] === 'Manager') {
                    echo "Ruolo di controllo completo sul database del B&B.";
                } elseif ($_SESSION['ruolo'] === 'Receptionist') {
                    echo "Gestione ospiti, prenotazioni e cassa del B&B.";
                } else {
                    echo "Gestione pulizia e stato di manutenzione delle camere.";
                }
                ?>
            </p>
        </div>
    </div>

    <!-- Form Cambio Password -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Cambia Password di Accesso</h5>
        </div>
        <div class="card-body">

            <?php if ($success_msg): ?>
                <div class="alert alert-success font-semibold"><?= $success_msg ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="alert alert-danger font-semibold"><?= $error_msg ?></div>
            <?php endif; ?>

            <form method="POST" class="d-flex flex-column gap-3">
                
                <div>
                    <label class="form-label">Vecchia Password</label>
                    <input type="password" name="old_password" class="form-control" required>
                </div>

                <div>
                    <label class="form-label">Nuova Password</label>
                    <input type="password" name="new_password" class="form-control" required>
                </div>

                <div>
                    <label class="form-label">Conferma Nuova Password</label>
                    <input type="password" name="confirm_password" class="form-control" required>
                </div>

                <div class="d-flex justify-content-end mt-2">
                    <button type="submit" class="btn btn-insert">Aggiorna Password</button>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
