<?php
require_once __DIR__ . "/_guard.php";
require_once __DIR__ . "/_fichiers.php";
$d  = lireDonnees();
$id = entierPositif($d['id'] ?? null, "La réclamation");
$filiereAdmin = (int)($_SESSION['filiere_id'] ?? 0);

try {
    // L'admin ne gère que les réclamations de sa filière (comme dans la supervision)
    $stmt = $pdo->prepare(
        "SELECT r.fichiers FROM reclamation r JOIN matiere m ON m.id = r.matiere_id WHERE r.id = ? AND m.filiere_id = ?"
    );
    $stmt->execute([$id, $filiereAdmin]);
    $ligne = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$ligne) {
        reponse(false, "Réclamation introuvable.", [], 404);
    }

    $pdo->prepare("DELETE FROM reclamation WHERE id = ?")->execute([$id]);
    supprimerFichiers([$ligne['fichiers']]);

    reponse(true, "Réclamation supprimée.");
} catch (PDOException $e) {
    error_log("delete_reclamation.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la suppression.", [], 500);
}
