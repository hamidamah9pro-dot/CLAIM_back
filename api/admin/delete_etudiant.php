<?php
require_once __DIR__ . "/_guard.php";
require_once __DIR__ . "/_fichiers.php";
$d  = lireDonnees();
$id = entierPositif($d['id'] ?? null, "L'étudiant");

try {
    if (!existe($pdo, "SELECT 1 FROM utilisateurs WHERE id = ?", [$id])) {
        reponse(false, "Étudiant introuvable.", [], 404);
    }
    // Ses réclamations sont supprimées avec lui (ON DELETE CASCADE) : on récupère leurs pièces jointes avant
    $stmt = $pdo->prepare("SELECT fichiers FROM reclamation WHERE utilisateur_id = ?");
    $stmt->execute([$id]);
    $fichiers = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $pdo->prepare("DELETE FROM utilisateurs WHERE id = ?")->execute([$id]);
    supprimerFichiers($fichiers);

    reponse(true, "Étudiant supprimé.");
} catch (PDOException $e) {
    error_log("delete_etudiant.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la suppression.", [], 500);
}
