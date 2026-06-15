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

$stmt = $conn->prepare("DELETE FROM servizi_extra WHERE ID_Servizio = ?");

if ($stmt->execute([$id])) {
    header("Location: servizi_extra.php");
    exit;
} else {
    echo "Errore durante l'eliminazione.";
}
?>
