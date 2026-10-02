<?php
// Les valeurs viennent des variables d'environnement (fichier .env via Docker).
// Les valeurs par défaut correspondent à l'ancienne config locale (XAMPP).
$host     = getenv('DB_HOST')     ?: 'localhost';
$port     = getenv('DB_PORT')     ?: '3306';
$dbname   = getenv('DB_NAME')     ?: 'hamid';
$username = getenv('DB_USER')     ?: 'root';
$password = getenv('DB_PASSWORD');
if ($password === false) { $password = ''; }

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8", $username, $password);
    // Activer les erreurs PDO
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

} catch (PDOException $e) {
    die("Erreur de connexion à la base de données: " . $e->getMessage());
}
?>
