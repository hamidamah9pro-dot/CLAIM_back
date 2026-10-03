<?php
session_start();
require_once "../config/database.php";
require_once __DIR__ . "/supabase_storage.php";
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
$temp_session_id  = $_POST['temp_session_id'] ?? ''; // photo prise via smartphone (flux QR Code)

$utilisateur_id = $_SESSION['etudiant_id'];
$niveau         = $_SESSION['niveau'] ?? 'NON_DEFINI';

// 3. Validation des champs obligatoires (avant toute manipulation de fichier)
if (!$matiere_id || $note_actuelle === null || $note_actuelle === '' ||
    $note_reclamee === null || $note_reclamee === '' || !$motif) {
    reponse(false, "Tous les champs sont obligatoires.");
}
if (!in_array($type, ['NOTE', 'EXAMEN'], true)) { $type = 'NOTE'; }

// 4. Pièce jointe (optionnelle) : deux sources possibles
//    a) fichier envoyé directement ($_FILES['fichiers'])  -> PC (upload) ou mobile (caméra)
//    b) photo temporaire prise par smartphone (temp_session_id) -> déplacée depuis uploads/temp/
$uploadDir = __DIR__ . "/../uploads/";
$tempDir   = $uploadDir . "temp/";
$nom_fichier_final = null;
$source_tmp  = null;   // chemin source à déplacer
$from_upload = false;  // true = move_uploaded_file, false = rename (fichier temp)

if (isset($_FILES['fichiers']) && $_FILES['fichiers']['error'] !== UPLOAD_ERR_NO_FILE) {
    $f = $_FILES['fichiers'];

    if ($f['error'] !== UPLOAD_ERR_OK) {
        reponse(false, ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE)
            ? "Le fichier est trop volumineux."
            : "Erreur lors de l'envoi du fichier.");
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        reponse(false, "Le fichier dépasse la taille maximale de 5 Mo.");
    }

    $extension = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
        reponse(false, "Format non autorisé. Formats acceptés : JPG, PNG, PDF.");
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
        reponse(false, "Le contenu du fichier n'est pas valide (JPG, PNG ou PDF attendu).");
    }

    $nom_fichier_final = "rec_" . uniqid() . "_" . time() . "." . $extension;
    $source_tmp  = $f['tmp_name'];
    $from_upload = true;
    $source_mime = $mime;

} elseif ($temp_session_id !== '') {
    // Le client n'envoie que l'identifiant : le chemin est reconstruit côté serveur
    if (!preg_match('/^[a-f0-9]{32}$/', $temp_session_id)) {
        reponse(false, "Identifiant de photo temporaire invalide.");
    }
    $temp_file = $tempDir . "TEMP_" . $temp_session_id . ".jpg";
    if (!is_file($temp_file)) {
        reponse(false, "La photo du smartphone est introuvable ou a expiré. Veuillez la reprendre.");
    }

    $nom_fichier_final = "rec_" . uniqid() . "_" . time() . ".jpg";
    $source_tmp  = $temp_file;
    $from_upload = false;
    $source_mime = 'image/jpeg';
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

    // 6. Envoi définitif du fichier vers Supabase Storage (tout est validé)
    $uploaded = false;
    if ($source_tmp !== null) {
        $url = uploadToSupabaseStorage($source_tmp, $nom_fichier_final, $source_mime);
        if ($url === false) {
            reponse(false, "Erreur lors de l'enregistrement du fichier. Réessayez dans un instant.");
        }
        $uploaded = true;
    }

    // 7. Insertion dans la table reclamation (le nom du fichier final va dans "fichiers")
    $sqlInsert = "INSERT INTO reclamation (
        utilisateur_id, prof_id, matiere_id, note_actuelle,
        note_reclamee, motif, fichiers, statut, type, date_reclamation, retour_prof
    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'EN_ATTENTE', ?, NOW(), '')";

    $stmtInsert = $pdo->prepare($sqlInsert);
    $success = $stmtInsert->execute([
        $utilisateur_id, $prof_id, (int)$matiere_id, $note_actuelle,
        $note_reclamee, $motif, $nom_fichier_final ?? '', $type
    ]);

    // Échec d'insertion : on retire le fichier du bucket pour ne pas laisser d'orphelin
    if (!$success && $uploaded) { deleteFromSupabaseStorage($nom_fichier_final); }

    // Succès : la photo temporaire du smartphone n'est plus utile
    if ($success && !$from_upload && $source_tmp !== null && is_file($source_tmp)) { @unlink($source_tmp); }

    reponse($success, $success ? "Réclamation envoyée avec succès !" : "Erreur technique lors de l'enregistrement.");

} catch (PDOException $e) {
    if (!empty($uploaded)) { deleteFromSupabaseStorage($nom_fichier_final); }
    error_log("create.php SQL: " . $e->getMessage());
    reponse(false, "Erreur technique lors de l'enregistrement.");
}