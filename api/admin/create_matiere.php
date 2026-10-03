<?php
require_once __DIR__ . "/_guard.php";
$d = lireDonnees();

$nom     = majuscules(champ($d, 'nom', 100, "Le nom de la matière"));
$filiere = entierPositif($d['filiere_id'] ?? null, "La filière");

try {
    if (!existe($pdo, "SELECT 1 FROM filiere WHERE id = ?", [$filiere])) {
        reponse(false, "Cette filière n'existe pas.", [], 400);
    }
    if (existe($pdo, "SELECT 1 FROM matiere WHERE UPPER(nom) = ? AND filiere_id = ?", [$nom, $filiere])) {
        reponse(false, "Cette matière existe déjà dans cette filière.", [], 409);
    }

    $stmt = $pdo->prepare("INSERT INTO matiere (nom, filiere_id) VALUES (?, ?)");
    $stmt->execute([$nom, $filiere]);

    reponse(true, "Matière créée : $nom.");
} catch (PDOException $e) {
    error_log("create_matiere.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la création.", [], 500);
}
