<?php
session_start();
require_once "../config/database.php";
require_once __DIR__ . "/supabase_storage.php";
require_once __DIR__ . "/pieces_jointes.php";
header("Content-Type: application/json");

function reponse($success, $message) {
    echo json_encode(["success" => $success, "message" => $message]);
    exit;
}

// 1. Vérification de la session
if (!isset($_SESSION['etudiant_id'])) {
    reponse(false, "Vous devez être connecté.");
}

// 2. Récupération des données via $_POST (FormData côté JS)
$matiere_id       = $_POST['matiere_id'] ?? null;
$note_actuelle    = $_POST['note_actuelle'] ?? null;
$note_reclamee    = $_POST['note_reclamee'] ?? null;
$motif            = $_POST['motif'] ?? null;
$type             = $_POST['type'] ?? 'NOTE'; // 'NOTE' ou 'EXAMEN'
$temp_session_id  = $_POST['temp_session_id'] ?? ''; // photos prises via smartphone (flux QR Code)

$utilisateur_id = $_SESSION['etudiant_id'];
$niveau         = $_SESSION['niveau'] ?? 'NON_DEFINI';

// 3. Validation des champs obligatoires (avant toute manipulation de fichier)
if (!$matiere_id || $note_actuelle === null || $note_actuelle === '' ||
    $note_reclamee === null || $note_reclamee === '' || !$motif) {
    reponse(false, "Tous les champs sont obligatoires.");
}
if (!in_array($type, ['NOTE', 'EXAMEN'], true)) { $type = 'NOTE'; }

// 4. Pièces jointes (optionnelles, plusieurs possibles) : deux sources qui peuvent se cumuler
//    a) fichiers envoyés directement ($_FILES['fichiers'] / 'fichiers[]') -> PC (upload) ou mobile (caméra)
//    b) photos temporaires prises par smartphone (temp_session_id) -> lues depuis uploads/temp/
$uploadDir = __DIR__ . "/../uploads/";
$tempDir   = $uploadDir . "temp/";
$sources   = [];   // chaque entrée : ['path' => ..., 'ext' => ..., 'mime' => ..., 'temp' => bool]
$sidTemp   = null; // identifiant de session QR valide (sert au nettoyage final)

// 4a. Fichiers envoyés directement
foreach (pjFichiersEnvoyes('fichiers') as $f) {
    $label = $f['name'] !== '' ? "« " . $f['name'] . " » : " : "";

    if ($f['error'] !== UPLOAD_ERR_OK) {
        reponse(false, $label . (($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE)
            ? "fichier trop volumineux."
            : "erreur lors de l'envoi du fichier."));
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        reponse(false, $label . "le fichier dépasse la taille maximale de 5 Mo.");
    }

    $extension = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
        reponse(false, $label . "format non autorisé. Formats acceptés : JPG, PNG, PDF.");
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
        reponse(false, $label . "le contenu du fichier n'est pas valide (JPG, PNG ou PDF attendu).");
    }

    $sources[] = ['path' => $f['tmp_name'], 'ext' => $extension, 'mime' => $mime, 'temp' => false];
}

// 4b. Photos du smartphone (session QR Code)
if ($temp_session_id !== '') {
    // Le client n'envoie que l'identifiant : les chemins sont reconstruits côté serveur
    if (!preg_match('/^[a-f0-9]{32}$/', $temp_session_id)) {
        reponse(false, "Identifiant de photo temporaire invalide.");
    }
    $sidTemp = $temp_session_id;

    // Toutes les photos de la session (+ ancien nom unique pour compatibilité)
    $toutes = glob($tempDir . 'TEMP_' . $sidTemp . '_*.jpg') ?: [];
    if (is_file($tempDir . 'TEMP_' . $sidTemp . '.jpg')) { $toutes[] = $tempDir . 'TEMP_' . $sidTemp . '.jpg'; }

    // L'étudiant a pu retirer certaines photos dans l'aperçu : le client envoie celles à conserver (temp_keep[])
    if (isset($_POST['temp_keep']) && is_array($_POST['temp_keep'])) {
        $garder = array_map('basename', array_map('strval', $_POST['temp_keep']));
        $toutes = array_values(array_filter($toutes, fn($p) => in_array(basename($p), $garder, true)));
    }

    if (empty($toutes) && empty($sources)) {
        reponse(false, "Les photos du smartphone sont introuvables ou ont expiré. Veuillez les reprendre.");
    }
    foreach ($toutes as $p) {
        $sources[] = ['path' => $p, 'ext' => 'jpg', 'mime' => 'image/jpeg', 'temp' => true];
    }
}

if (count($sources) > PJ_MAX_FICHIERS) {
    reponse(false, "Maximum " . PJ_MAX_FICHIERS . " pièces jointes par réclamation (vous en avez " . count($sources) . ").");
}

$uploades = []; // noms déjà envoyés dans le bucket (pour pouvoir annuler en cas d'erreur)

function annulerUploads(array $noms) {
    foreach ($noms as $nom) { deleteFromSupabaseStorage($nom); }
}

try {
    // 5. Recherche du professeur affecté
    $sqlProf = "SELECT id FROM prof WHERE matiere_id = ? AND TRIM(niveau) = ? LIMIT 1";
    $stmtProf = $pdo->prepare($sqlProf);
    $stmtProf->execute([(int)$matiere_id, trim($niveau)]);
    $prof = $stmtProf->fetch(PDO::FETCH_ASSOC);

    if (!$prof) {
        reponse(false, "Aucun professeur n'est affecté à cette matière pour votre niveau ($niveau).");
    }
    $prof_id = $prof['id'];

    // 6. Envoi définitif des fichiers vers Supabase Storage (tout est validé)
    //    Si un seul envoi échoue, on retire ceux déjà envoyés : tout ou rien.
    $base = "rec_" . uniqid() . "_" . time();
    foreach ($sources as $i => $s) {
        $nom = $base . "_" . $i . "." . $s['ext'];
        $url = uploadToSupabaseStorage($s['path'], $nom, $s['mime']);
        if ($url === false) {
            annulerUploads($uploades);
            reponse(false, "Erreur lors de l'enregistrement d'un fichier. Réessayez dans un instant.");
        }
        $uploades[] = $nom;
    }

    // 7. Insertion dans la table reclamation (noms séparés par des virgules dans "fichiers")
    $sqlInsert = "INSERT INTO reclamation (
        utilisateur_id, prof_id, matiere_id, note_actuelle,
        note_reclamee, motif, fichiers, statut, type, date_reclamation, retour_prof
    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'EN_ATTENTE', ?, NOW(), '')";

    $stmtInsert = $pdo->prepare($sqlInsert);
    $success = $stmtInsert->execute([
        $utilisateur_id, $prof_id, (int)$matiere_id, $note_actuelle,
        $note_reclamee, $motif, pjChaine($uploades), $type
    ]);

    // Échec d'insertion : on retire les fichiers du bucket pour ne pas laisser d'orphelins
    if (!$success) { annulerUploads($uploades); }

    // Succès : les photos temporaires du smartphone (même celles retirées par l'étudiant) ne servent plus
    if ($success && $sidTemp !== null) {
        foreach (glob($tempDir . 'TEMP_' . $sidTemp . '*.jpg') ?: [] as $tmp) { @unlink($tmp); }
    }

    reponse($success, $success ? "Réclamation envoyée avec succès !" : "Erreur technique lors de l'enregistrement.");

} catch (PDOException $e) {
    annulerUploads($uploades);
    error_log("create.php SQL: " . $e->getMessage());
    reponse(false, "Erreur technique lors de l'enregistrement.");
}
