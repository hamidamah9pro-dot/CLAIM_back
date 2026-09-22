<?php
$host = "localhost";  // ou 127.0.0.1
$dbname = "hamid"; // nom de ta base de données
$username = "root";    // ton utilisateur MySQL (par défaut root)
$password = "";        // ton mot de passe MySQL (souvent vide en local)

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    // Activer les erreurs PDO
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    

} catch (PDOException $e) {
    die("Erreur de connexion à la base de données: " . $e->getMessage());
}
?>
