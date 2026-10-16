<?php
/**
 * Reçoit une photo envoyée depuis le smartphone (mobile_cam.html)
 * et la stocke de manière cumulative dans api/uploads/temp/TEMP_<session_id>_<uniqid>.jpg
 *
 * Ce endpoint est appelé depuis le téléphone, qui n'est PAS connecté au compte étudiant :
 * la protection repose sur le session_id, aléatoire (128 bits).
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($success, $message, $code = 200, $data = []) {
    http_response_code($code);
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $data));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    out(false, "Méthode non autorisée.", 405);
}

// 1. Validation du session_id (32 caractères hexadécimaux pour éviter toute traversée de dossier)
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
if ($f['size'] > 10 * 1024 * 1024) { // 10 Mo max
    out(false, "La photo dépasse 10 Mo.", 400);
}

// 3. Vérification du type MIME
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
    if (filemtime($old) < time() - 3600) { 
        @unlink($old); 
    }
}

// Nom unique pour chaque photo de la session (session_id + microtime + court hash aléatoire)
$photoUniqId = microtime(true) . '_' . substr(bin2hex(random_bytes(4)), 0, 8);
$dest = $dir . 'TEMP_' . $sid . '_' . $photoUniqId . '.jpg';

// 5. Traitement / Conversion en JPEG (redimensionnement & suppression EXIF)
$raw = file_get_contents($f['tmp_name']);
if (function_exists('imagecreatefromstring')) {
    $src = @imagecreatefromstring($raw);
    if (!$src) { 
        out(false, "Image illisible.", 400); 
    }

    $w = imagesx($src); 
    $h = imagesy($src);
    $max = 2000;
    $ratio = max($w, $h) > $max ? $max / max($w, $h) : 1;
    $nw = max(1, (int) round($w * $ratio));
    $nh = max(1, (int) round($h * $ratio));

    $img = imagecreatetruecolor($nw, $nh);
    imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255)); // Fond blanc pour PNG transparents
    imagecopyresampled($img, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($src);

    ob_start();
    imagejpeg($img, null, 85);
    $data = ob_get_clean();
    imagedestroy($img);
} else {
    if ($mime !== 'image/jpeg') { 
        out(false, "Seul le format JPEG est accepté sur ce serveur.", 400); 
    }
    $data = $raw;
}

// 6. Écriture exclusive avec nom unique
$fh = @fopen($dest, 'xb');
if (!$fh) {
    out(false, "Erreur lors de la sauvegarde de la photo.", 500);
}
fwrite($fh, $data);
fclose($fh);

out(true, "Photo enregistrée avec succès.", 200, [
    'file_id' => $photoUniqId
]);