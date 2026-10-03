<?php
require_once __DIR__ . "/_guard.php";
$d  = lireDonnees();
$id = entierPositif($d['id'] ?? null, "La matière");

try {
    if (!existe($pdo, "SELECT 1 FROM matiere WHERE id = ?", [$id])) {
        reponse(false, "Matière introuvable.", [], 404);
    }
    // CASCADE : supprimer la matière effacerait ses professeurs et réclamations. On refuse si elle est utilisée.
    $stmt = $pdo->prepare("SELECT (SELECT COUNT(*) FROM prof WHERE matiere_id = ?) AS p, (SELECT COUNT(*) FROM reclamation WHERE matiere_id = ?) AS r");
    $stmt->execute([$id, $id]);
    $n = $stmt->fetch(PDO::FETCH_ASSOC);
    $liens = [];
    if ((int)$n['p'] > 0) { $liens[] = (int)$n['p'] . " professeur(s)"; }
    if ((int)$n['r'] > 0) { $liens[] = (int)$n['r'] . " réclamation(s)"; }
    if ($liens) {
        reponse(false, "Suppression impossible : cette matière est liée à " . implode(' et ', $liens) . ".", [], 409);
    }

    $pdo->prepare("DELETE FROM matiere WHERE id = ?")->execute([$id]);
    reponse(true, "Matière supprimée.");
} catch (PDOException $e) {
    error_log("delete_matiere.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la suppression.", [], 500);
}
