<?php
require_once __DIR__ . "/_guard.php";
$d = lireDonnees();

$nom = majuscules(champ($d, 'nom', 225, "Le nom de la filière"));

try {
    if (existe($pdo, "SELECT 1 FROM filiere WHERE UPPER(nom) = ?", [$nom])) {
        reponse(false, "Cette filière existe déjà.", [], 409);
    }

    $stmt = $pdo->prepare("INSERT INTO filiere (nom) VALUES (?)");
    $stmt->execute([$nom]);

    reponse(true, "Filière créée : $nom.");
} catch (PDOException $e) {
    error_log("create_filiere.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la création.", [], 500);
}
