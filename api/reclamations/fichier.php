<?php
/**
 * Affichage d'une pièce jointe : fichier.php?f=rec_xxx.jpg
 * Redirige vers le fichier dans Supabase Storage (l'adresse du bucket reste côté serveur).
 */
require_once __DIR__ . '/supabase_storage.php';

$f = $_GET['f'] ?? '';
// Nom généré par create.php : lettres, chiffres, _ . - uniquement
if (!preg_match('/^rec_[A-Za-z0-9_]+\.(jpg|jpeg|png|pdf)$/i', $f)) {
    http_response_code(400);
    exit('Nom de fichier invalide.');
}
if (supabaseConfig()['url'] === '') {
    http_response_code(500);
    exit('Stockage non configuré.');
}
header('Cache-Control: private, max-age=300');
header('Location: ' . supabasePublicUrl($f), true, 302);
exit;
