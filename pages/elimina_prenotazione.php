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

$id = (int)$_GET['id'];

// Controlliamo lo stato della prenotazione prima di procedere
$force = isset($_GET['force']) && $_GET['force'] == 1;
$stmt_check = $conn->prepare("SELECT Stato FROM prenotazioni WHERE ID_Prenotazione = ?");
$stmt_check->execute([$id]);
$pren = $stmt_check->fetch();

if (!$pren) {
    die("Prenotazione non trovata.");
}

$is_active = in_array($pren['Stato'], ['Confermata', 'Check-In effettuato']);

if ($is_active && !$force) {
    // Se è ancora attiva e non è forzata, la reindirizziamo alla procedura di annullamento guidato
    header("Location: annulla_prenotazione.php?id=" . $id);
    exit;
}

// Procediamo con la rimozione definitiva di tutti i dati collegati (hard delete)
try {
    $conn->beginTransaction();

    $stmt1 = $conn->prepare("DELETE FROM dettagli_prenotazione WHERE ID_Prenotazione = ?");
    $stmt1->execute([$id]);

    $stmt2 = $conn->prepare("DELETE FROM `cassa/pagamenti` WHERE ID_Prenotazione = ?");
    $stmt2->execute([$id]);

    $stmt3 = $conn->prepare("DELETE FROM prenotazioni WHERE ID_Prenotazione = ?");
    $stmt3->execute([$id]);

    $conn->commit();
    header("Location: prenotazioni.php");
    exit;
} catch (PDOException $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    die("Errore durante l'eliminazione definitiva: " . $e->getMessage());
}
?>
