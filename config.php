<?php

// Security Headers per prevenire attacchi comuni
header("X-Frame-Options: DENY"); // Previene il Clickjacking
header("X-Content-Type-Options: nosniff"); // Previene il MIME-Sniffing
header("X-XSS-Protection: 1; mode=block"); // Attiva la protezione XSS nativa del browser

$host = "localhost";
$user = "root";
$pass = "";
$dbname = "gestionale_bnb";

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    // Configura PDO per lanciare eccezioni in caso di errore
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Imposta il fetch mode predefinito ad associativo
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Errore connessione: " . $e->getMessage());
}
?>
