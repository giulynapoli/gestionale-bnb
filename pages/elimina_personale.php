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

$stmt = $conn->prepare("DELETE FROM personale WHERE ID_Personale = ?");

if ($stmt->execute([$id])) {
    header("Location: personale.php");
    exit;
} else {
    echo "Errore durante l'eliminazione.";
}
?>
