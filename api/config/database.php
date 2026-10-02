<?php
// Les valeurs viennent des variables d'environnement
// (fichier .env en local via Docker, onglet Environment sur Render).
$driver   = getenv('DB_DRIVER')   ?: 'pgsql';          // pgsql (Supabase) ou mysql
$host     = getenv('DB_HOST')     ?: 'localhost';
$port     = getenv('DB_PORT')     ?: ($driver === 'mysql' ? '3306' : '5432');
$dbname   = getenv('DB_NAME')     ?: ($driver === 'mysql' ? 'hamid' : 'postgres');
$username = getenv('DB_USER')     ?: ($driver === 'mysql' ? 'root' : 'postgres');
$password = getenv('DB_PASSWORD');
if ($password === false) { $password = ''; }
$sslmode  = getenv('DB_SSLMODE')  ?: 'require';        // "disable" pour la base locale Docker

try {
    if ($driver === 'mysql') {
        $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8";
    } else {
        $dsn = "pgsql:host=$host;port=$port;dbname=$dbname;sslmode=$sslmode";
    }

    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        // Nécessaire avec le pooler Supabase (mode transaction)
        PDO::ATTR_EMULATE_PREPARES => true,
    ]);

} catch (PDOException $e) {
    // Le détail technique va dans les logs (visibles sur Render), pas au visiteur.
    error_log("Connexion DB échouée: " . $e->getMessage());
    http_response_code(500);
    header("Content-Type: application/json");
    echo json_encode([
        "success" => false,
        "message" => "Erreur de connexion à la base de données"
    ]);
    exit;
}
?>
