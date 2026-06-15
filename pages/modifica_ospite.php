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
    die("ID ospite mancante.");
}

$id = (int) $_GET['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $Nome            = $_POST['Nome'];
    $Cognome         = $_POST['Cognome'];
    $TipoDocumento   = $_POST['TipoDocumento'];
    $NumeroDocumento = $_POST['NumeroDocumento'];
    $Nazionalità     = $_POST['Nazionalità'];
    $Telefono        = $_POST['Telefono'];
    $Email           = $_POST['Email'];
    $DataNascita     = $_POST['DataNascita'];
    $Indirizzo       = $_POST['Indirizzo'];
    $Note            = $_POST['Note'];

    $queryUpdate = "
        UPDATE ospiti SET
            Nome = :Nome,
            Cognome = :Cognome,
            TipoDocumento = :TipoDocumento,
            NumeroDocumento = :NumeroDocumento,
            Nazionalità = :Nazionalita,
            Telefono = :Telefono,
            Email = :Email,
            DataNascita = :DataNascita,
            Indirizzo = :Indirizzo,
            Note = :Note
        WHERE ID_Ospite = :id
    ";

    $stmt = $conn->prepare($queryUpdate);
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
            ':Note' => $Note,
            ':id' => $id
        ]);
        $_SESSION['success_message'] = "Dati dell'ospite modificati con successo!";
        header("Location: ospiti.php");
        exit;
    } catch (PDOException $e) {
        echo "Errore aggiornamento: " . $e->getMessage();
        exit;
    }
}

$query  = "SELECT * FROM ospiti WHERE ID_Ospite = :id";
$stmt = $conn->prepare($query);
$stmt->execute([':id' => $id]);
$ospite = $stmt->fetch();

if (!$ospite) {
    die("Ospite non trovato.");
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Modifica Ospite</title>

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.1">
</head>

<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <div class="card mb-4">
        <div class="card-header bg-warning text-dark d-flex justify-content-between align-items-center">
            <h3 class="mb-0">Modifica Ospite</h3>
            <a href="ospiti.php" class="btn btn-sm btn-outline-dark">&larr; Torna Indietro</a>
        </div>

        <div class="card-body">

            <form method="POST" class="needs-validation" novalidate id="ospiteForm">

                <div class="mb-3">
                    <label class="form-label">Nome</label>
                    <input type="text" name="Nome" class="form-control"
                           value="<?= htmlspecialchars($ospite['Nome']) ?>" required>
                    <div class="invalid-feedback">Inserisci un nome valido.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Cognome</label>
                    <input type="text" name="Cognome" class="form-control"
                           value="<?= htmlspecialchars($ospite['Cognome']) ?>" required>
                    <div class="invalid-feedback">Inserisci un cognome valido.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Tipo Documento</label>
                    <select name="TipoDocumento" class="form-select" required>
                        <option value="Carta d'Identità"
                            <?= $ospite['TipoDocumento'] === "Carta d'Identità" ? 'selected' : '' ?>>
                            Carta d'Identità
                        </option>
                        <option value="Passaporto"
                            <?= $ospite['TipoDocumento'] === "Passaporto" ? 'selected' : '' ?>>
                            Passaporto
                        </option>
                        <option value="Patente"
                            <?= $ospite['TipoDocumento'] === "Patente" ? 'selected' : '' ?>>
                            Patente
                        </option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Numero Documento</label>
                    <input type="text" name="NumeroDocumento" class="form-control"
                           value="<?= htmlspecialchars($ospite['NumeroDocumento']) ?>" required>
                    <div class="invalid-feedback">Inserisci il numero del documento.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Nazionalità</label>
                    <input type="text" name="Nazionalità" class="form-control"
                           value="<?= htmlspecialchars($ospite['Nazionalità']) ?>" required>
                    <div class="invalid-feedback">Inserisci la nazionalità.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Telefono</label>
                    <input type="text" name="Telefono" id="Telefono" class="form-control"
                           value="<?= htmlspecialchars($ospite['Telefono']) ?>" pattern="^[+]?[0-9\s-]{5,20}$">
                    <div class="invalid-feedback">Inserisci un numero valido (es. +39 333 1234567).</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="Email" class="form-control"
                           value="<?= htmlspecialchars($ospite['Email']) ?>">
                    <div class="invalid-feedback">Inserisci un indirizzo email valido.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Data di Nascita</label>
                    <input type="date" name="DataNascita" id="DataNascita" class="form-control"
                           value="<?= htmlspecialchars($ospite['DataNascita']) ?>">
                    <div class="invalid-feedback">La data di nascita deve essere nel passato.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Indirizzo</label>
                    <input type="text" name="Indirizzo" class="form-control"
                           value="<?= htmlspecialchars($ospite['Indirizzo']) ?>">
                </div>

                <div class="mb-3">
                    <label class="form-label">Note</label>
                    <textarea name="Note" class="form-control" rows="3"><?= htmlspecialchars($ospite['Note']) ?></textarea>
                </div>

                <button type="submit" class="btn btn-warning">Salva modifiche</button>
                <a href="ospiti.php" class="btn btn-secondary">Annulla</a>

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
