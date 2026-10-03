<?php
require_once __DIR__ . "/_guard.php";
require_once __DIR__ . "/_fichiers.php";
$d  = lireDonnees();
$id = entierPositif($d['id'] ?? null, "Le professeur");

try {
    if (!existe($pdo, "SELECT 1 FROM prof WHERE id = ?", [$id])) {
        reponse(false, "Professeur introuvable.", [], 404);
    }
    $stmt = $pdo->prepare("SELECT fichiers FROM reclamation WHERE prof_id = ?");
    $stmt->execute([$id]);
    $fichiers = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $pdo->prepare("DELETE FROM prof WHERE id = ?")->execute([$id]);
    supprimerFichiers($fichiers);

    reponse(true, "Professeur supprimé.");
} catch (PDOException $e) {
    error_log("delete_prof.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la suppression.", [], 500);
}
