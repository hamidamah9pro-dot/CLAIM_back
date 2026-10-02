<?php
/**
 * Reçoit la photo envoyée depuis le smartphone (mobile_cam.html)
 * et la stocke dans api/uploads/temp/TEMP_<session_id>.jpg
 *
 * Ce endpoint est appelé depuis le téléphone, qui n'est PAS connecté au compte étudiant :
 * la protection repose sur le session_id, aléatoire (128 bits) et à usage unique.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($success, $message, $code = 200) {
    http_response_code($code);
    echo json_encode(['success' => $success, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    out(false, "Méthode non autorisée.", 405);
}

// 1. session_id : 32 caractères hexadécimaux (empêche toute injection de chemin type ../)
$sid = $_POST['session_id'] ?? '';
if (!preg_match('/^[a-f0-9]{32}$/', $sid)) {
    out(false, "Session invalide.", 400);
}

// 2. Fichier reçu
if (!isset($_FILES['photo'])) {
    out(false, "Aucune photo reçue.", 400);
}
$f = $_FILES['photo'];
if ($f['error'] !== UPLOAD_ERR_OK) {
    $msg = ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE)
        ? "La photo est trop volumineuse."
        : "Erreur lors de l'envoi (code " . $f['error'] . ").";
    out(false, $msg, 400);
}
if ($f['size'] > 10 * 1024 * 1024) {
    out(false, "La photo dépasse 10 Mo.", 400);
}

// 3. Vrai type MIME (on ne se fie pas au nom ni au type annoncé par le navigateur)
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = $finfo->file($f['tmp_name']);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    out(false, "Format d'image non supporté (JPG, PNG ou WebP).", 400);
}

// 4. Dossier temporaire + nettoyage des fichiers de plus d'1 heure
$dir = __DIR__ . '/../uploads/temp/';
if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
    out(false, "Impossible de créer le dossier temporaire.", 500);
}
foreach (glob($dir . 'TEMP_*.jpg') ?: [] as $old) {
    if (filemtime($old) < time() - 3600) { @unlink($old); }
}

$dest = $dir . 'TEMP_' . $sid . '.jpg';

// 5. Conversion en JPEG propre (réduit la taille, supprime les métadonnées et tout contenu caché)
$raw = file_get_contents($f['tmp_name']);
if (function_exists('imagecreatefromstring')) {
    $src = @imagecreatefromstring($raw);
    if (!$src) { out(false, "Image illisible.", 400); }

    $w = imagesx($src); $h = imagesy($src);
    $max = 2000;
    $ratio = max($w, $h) > $max ? $max / max($w, $h) : 1;
    $nw = max(1, (int) round($w * $ratio));
    $nh = max(1, (int) round($h * $ratio));

    $img = imagecreatetruecolor($nw, $nh);
    imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255)); // fond blanc (PNG transparents)
    imagecopyresampled($img, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($src);

    ob_start();
    imagejpeg($img, null, 85);
    $data = ob_get_clean();
    imagedestroy($img);
} else {
    // Sans GD, on n'accepte que du JPEG tel quel
    if ($mime !== 'image/jpeg') { out(false, "Seul le format JPEG est accepté sur ce serveur.", 400); }
    $data = $raw;
}

// 6. Écriture exclusive ('x') : refuse d'écraser une photo déjà envoyée pour cette session
$fh = @fopen($dest, 'xb');
if (!$fh) {
    out(false, "Une photo a déjà été envoyée pour cette session.", 409);
}
fwrite($fh, $data);
fclose($fh);

out(true, "Photo enregistrée.");