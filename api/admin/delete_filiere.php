<?php
require_once __DIR__ . "/_guard.php";
$d  = lireDonnees();
$id = entierPositif($d['id'] ?? null, "La filière");

function compter(PDO $pdo, string $table, int $id): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE filiere_id = ?");
    $stmt->execute([$id]);
    return (int)$stmt->fetchColumn();
}

try {
    if (!existe($pdo, "SELECT 1 FROM filiere WHERE id = ?", [$id])) {
        reponse(false, "Filière introuvable.", [], 404);
    }
    // Les clés étrangères sont en CASCADE : supprimer une filière non vide effacerait aussi ses étudiants,
    // professeurs, matières et réclamations. On refuse tant qu'elle n'est pas vide.
    $liens = [];
    if (($n = compter($pdo, 'matiere', $id)) > 0)      { $liens[] = "$n matière(s)"; }
    if (($n = compter($pdo, 'utilisateurs', $id)) > 0) { $liens[] = "$n étudiant(s)"; }
    if (($n = compter($pdo, 'prof', $id)) > 0)         { $liens[] = "$n professeur(s)"; }
    if (($n = compter($pdo, 'admin', $id)) > 0)        { $liens[] = "$n administrateur(s)"; }
    if ($liens) {
        reponse(false, "Suppression impossible : cette filière contient encore " . implode(', ', $liens) . ". Videz-la ou déplacez-les d'abord.", [], 409);
    }

    $pdo->prepare("DELETE FROM filiere WHERE id = ?")->execute([$id]);
    reponse(true, "Filière supprimée.");
} catch (PDOException $e) {
    error_log("delete_filiere.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la suppression.", [], 500);
}
