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

$query = "DELETE FROM camere WHERE ID_Camere = :id";
$stmt = $conn->prepare($query);
try {
    $stmt->execute([':id' => $id]);
    header("Location: camere.php");
    exit;
} catch (PDOException $e) {
    echo "Errore durante l'eliminazione: " . $e->getMessage();
}
?>
