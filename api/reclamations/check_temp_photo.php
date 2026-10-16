<?php
/**
 * Appelé en boucle (polling) par le PC : les photos du smartphone sont-elles arrivées ?
 * Réponse : { "found": true, "photos": ["api/uploads/temp/TEMP_xxx_1.jpg", ...] }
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
session_write_close(); // Libère le verrou de session pour éviter de bloquer les autres requêtes

// 1. Validation du session_id (32 caractères hexadécimaux)
$sid = $_GET['session_id'] ?? '';
if (!preg_match('/^[a-f0-9]{32}$/', $sid)) {
    http_response_code(400);
    echo json_encode(['found' => false, 'message' => 'Session invalide.']);
    exit;
}

$dir = __DIR__ . '/../uploads/temp/';

// 2. Recherche de toutes les photos correspondant à cette session
$files = glob($dir . 'TEMP_' . $sid . '_*.jpg') ?: [];

// Fallback : compatibilité si une photo utilise l'ancienne nomenclature unique
if (empty($files) && is_file($dir . 'TEMP_' . $sid . '.jpg')) {
    $files = [$dir . 'TEMP_' . $sid . '.jpg'];
}

// 3. Construction des chemins web relatifs
$photosUrls = [];
foreach ($files as $filePath) {
    $fileName = basename($filePath);
    // Ajout du timestamp de modification en paramètre GET pour éviter le cache navigateur
    $photosUrls[] = 'api/uploads/temp/' . $fileName . '?t=' . filemtime($filePath);
}

// 4. Réponse JSON
if (!empty($photosUrls)) {
    echo json_encode([
        'found'     => true,
        'count'     => count($photosUrls),
        'photos'    => $photosUrls,
        'temp_path' => $photosUrls[0] // Compatibilité avec l'ancien code mono-photo
    ]);
} else {
    echo json_encode([
        'found'  => false,
        'count'  => 0,
        'photos' => []
    ]);
}