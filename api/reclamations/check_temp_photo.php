<?php
/**
 * Appelé en boucle (polling) par le PC : la photo du smartphone est-elle arrivée ?
 * Réponse : { "found": true, "temp_path": "api/uploads/temp/TEMP_xxx.jpg" }
 */
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Seul l'étudiant connecté sur le PC peut interroger
if (!isset($_SESSION['etudiant_id'])) {
    http_response_code(401);
    echo json_encode(['found' => false, 'message' => 'Vous devez être connecté.']);
    exit;
}
session_write_close(); // libère le verrou de session : le polling ne bloque pas les autres requêtes

$sid = $_GET['session_id'] ?? '';
if (!preg_match('/^[a-f0-9]{32}$/', $sid)) {
    http_response_code(400);
    echo json_encode(['found' => false, 'message' => 'Session invalide.']);
    exit;
}

$file = __DIR__ . '/../uploads/temp/TEMP_' . $sid . '.jpg';

if (is_file($file)) {
    echo json_encode([
        'found'     => true,
        // chemin web relatif à la racine du site (recla.html est à la racine)
        'temp_path' => 'api/uploads/temp/TEMP_' . $sid . '.jpg'
    ]);
} else {
    echo json_encode(['found' => false]);
}