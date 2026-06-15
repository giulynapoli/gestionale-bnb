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
// Gestione del reindirizzamento "torna indietro"
$from = 'ospiti.php';
if (isset($_GET['from'])) {
    $from = $_GET['from'];
} elseif (isset($_POST['from'])) {
    $from = $_POST['from'];
}

$allowed_pages = ['ospiti.php', 'inserisci_prenotazione.php', 'modifica_prenotazione.php'];
$parsed_url = parse_url($from);
$path = basename($parsed_url['path'] ?? '');

if (!in_array($path, $allowed_pages)) {
    $from = 'ospiti.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $Nome = $_POST['Nome'];
    $Cognome = $_POST['Cognome'];
    $TipoDocumento = $_POST['TipoDocumento'];
    $NumeroDocumento = $_POST['NumeroDocumento'];
    $Nazionalità = $_POST['Nazionalità'];
    $Telefono = $_POST['Telefono'];
    $Email = $_POST['Email'];
    $DataNascita = $_POST['DataNascita'];
    $Indirizzo = $_POST['Indirizzo'];
    $Note = $_POST['Note'];

    $query = "INSERT INTO ospiti 
    (Nome, Cognome, TipoDocumento, NumeroDocumento, Nazionalità, Telefono, Email, DataNascita, Indirizzo, Note, DataRegistrazione)
    VALUES 
    (:Nome, :Cognome, :TipoDocumento, :NumeroDocumento, :Nazionalita, :Telefono, :Email, :DataNascita, :Indirizzo, :Note, NOW())";

    $stmt = $conn->prepare($query);
    try {
        $stmt->execute([
            ':Nome' => $Nome,
            ':Cognome' => $Cognome,
            ':TipoDocumento' => $TipoDocumento,
            ':NumeroDocumento' => $NumeroDocumento,
            ':Nazionalita' => $Nazionalità,
            ':Telefono' => $Telefono,
            ':Email' => $Email,
            ':DataNascita' => $DataNascita,
            ':Indirizzo' => $Indirizzo,
            ':Note' => $Note
        ]);
        $_SESSION['success_message'] = "Nuovo ospite inserito con successo!";
        $new_guest_id = $conn->lastInsertId();
        if (strpos($from, 'prenotazione.php') !== false) {
            $separator = (strpos($from, '?') === false) ? '?' : '&';
            header("Location: " . $from . $separator . "new_guest_id=" . $new_guest_id);
        } else {
            header("Location: " . $from);
        }
        exit;
    } catch (PDOException $e) {
        echo "Errore: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Inserisci Ospite</title>

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.4">
</head>

<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h3 class="mb-0">Inserisci Nuovo Ospite</h3>
            <a href="<?= htmlspecialchars($from) ?>" class="btn btn-sm btn-outline-secondary">&larr; Torna Indietro</a>
        </div>

        <div class="card-body">

            <form method="POST" class="row g-3 needs-validation" novalidate id="ospiteForm">
                <input type="hidden" name="from" value="<?= htmlspecialchars($from) ?>">

                <div class="col-md-6">
                    <label class="form-label">Nome</label>
                    <input type="text" name="Nome" class="form-control" required>
                    <div class="invalid-feedback">Inserisci un nome valido.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Cognome</label>
                    <input type="text" name="Cognome" class="form-control" required>
                    <div class="invalid-feedback">Inserisci un cognome valido.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Tipo Documento</label>
                    <select name="TipoDocumento" class="form-select" required>
                        <option value="Carta d'Identità">Carta d'Identità</option>
                        <option value="Passaporto">Passaporto</option>
                        <option value="Patente">Patente</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Numero Documento</label>
                    <input type="text" name="NumeroDocumento" class="form-control" required>
                    <div class="invalid-feedback">Inserisci il numero del documento.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Nazionalità</label>
                    <input type="text" name="Nazionalità" class="form-control" required>
                    <div class="invalid-feedback">Inserisci la nazionalità.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Telefono</label>
                    <input type="text" name="Telefono" id="Telefono" class="form-control" pattern="^[+]?[0-9\s-]{5,20}$">
                    <div class="invalid-feedback">Inserisci un numero valido (es. +39 333 1234567).</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Email</label>
                    <input type="email" name="Email" class="form-control">
                    <div class="invalid-feedback">Inserisci un indirizzo email valido.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Data di Nascita</label>
                    <input type="date" name="DataNascita" id="DataNascita" class="form-control">
                    <div class="invalid-feedback">La data di nascita deve essere nel passato.</div>
                </div>

                <div class="col-12">
                    <label class="form-label">Indirizzo</label>
                    <input type="text" name="Indirizzo" class="form-control">
                </div>

                <div class="col-12">
                    <label class="form-label">Note</label>
                    <textarea name="Note" class="form-control" rows="3"></textarea>
                </div>

                <div class="col-12 d-flex justify-content-between">
                    <a href="<?= htmlspecialchars($from) ?>" class="btn btn-secondary">Annulla</a>
                    <button type="submit" class="btn btn-insert">Inserisci</button>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
(() => {
  'use strict'

  const form = document.getElementById('ospiteForm')
  const birthdateInput = document.getElementById('DataNascita')
  
  if (birthdateInput) {
      const today = new Date().toISOString().split('T')[0]
      birthdateInput.setAttribute('max', today)
  }

  form.addEventListener('submit', event => {
    if (birthdateInput && birthdateInput.value) {
        const selectedDate = new Date(birthdateInput.value)
        const today = new Date()
        today.setHours(0, 0, 0, 0)
        
        if (selectedDate >= today) {
            birthdateInput.setCustomValidity('La data di nascita deve essere nel passato.')
        } else {
            birthdateInput.setCustomValidity('')
        }
    }

    if (!form.checkValidity()) {
      event.preventDefault()
      event.stopPropagation()
    }

    form.classList.add('was-validated')
  }, false)
})()
</script>
</body>
</html>
