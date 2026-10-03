<?php
require_once __DIR__ . "/_guard.php";
$d = lireDonnees();

$id      = entierPositif($d['id'] ?? null, "La matière");
$nom     = majuscules(champ($d, 'nom', 100, "Le nom de la matière"));
$filiere = entierPositif($d['filiere_id'] ?? null, "La filière");

try {
    $actuelle = $pdo->prepare("SELECT filiere_id FROM matiere WHERE id = ?");
    $actuelle->execute([$id]);
    $ligne = $actuelle->fetch(PDO::FETCH_ASSOC);
    if (!$ligne) {
        reponse(false, "Matière introuvable.", [], 404);
    }
    if (!existe($pdo, "SELECT 1 FROM filiere WHERE id = ?", [$filiere])) {
        reponse(false, "Cette filière n'existe pas.", [], 400);
    }
    // Changer de filière laisserait des professeurs rattachés à une matière d'une autre filière
    if ((int)$ligne['filiere_id'] !== $filiere && existe($pdo, "SELECT 1 FROM prof WHERE matiere_id = ?", [$id])) {
        reponse(false, "Des professeurs enseignent cette matière : modifiez d'abord leur affectation avant de changer sa filière.", [], 409);
    }
    if (existe($pdo, "SELECT 1 FROM matiere WHERE UPPER(nom) = ? AND filiere_id = ? AND id <> ?", [$nom, $filiere, $id])) {
        reponse(false, "Cette matière existe déjà dans cette filière.", [], 409);
    }

    $stmt = $pdo->prepare("UPDATE matiere SET nom = ?, filiere_id = ? WHERE id = ?");
    $stmt->execute([$nom, $filiere, $id]);

    reponse(true, "Matière modifiée : $nom.");
} catch (PDOException $e) {
    error_log("update_matiere.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la modification.", [], 500);
}
