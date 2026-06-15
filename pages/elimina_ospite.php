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

$query = "DELETE FROM ospiti WHERE ID_Ospite = :id";
$stmt = $conn->prepare($query);
try {
    $stmt->execute([':id' => $id]);
    header("Location: ospiti.php");
    exit;
} catch (PDOException $e) {
    echo "Errore eliminazione: " . $e->getMessage();
}
