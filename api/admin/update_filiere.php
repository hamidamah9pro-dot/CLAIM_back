<?php
require_once __DIR__ . "/_guard.php";
$d = lireDonnees();

$id  = entierPositif($d['id'] ?? null, "La filière");
$nom = majuscules(champ($d, 'nom', 225, "Le nom de la filière"));

try {
    if (!existe($pdo, "SELECT 1 FROM filiere WHERE id = ?", [$id])) {
        reponse(false, "Filière introuvable.", [], 404);
    }
    if (existe($pdo, "SELECT 1 FROM filiere WHERE UPPER(nom) = ? AND id <> ?", [$nom, $id])) {
        reponse(false, "Cette filière existe déjà.", [], 409);
    }

    $stmt = $pdo->prepare("UPDATE filiere SET nom = ? WHERE id = ?");
    $stmt->execute([$nom, $id]);

    reponse(true, "Filière modifiée : $nom.");
} catch (PDOException $e) {
    error_log("update_filiere.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la modification.", [], 500);
}
