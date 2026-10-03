<?php
// Listes pour remplir les menus déroulants des formulaires (filières et matières).
require_once __DIR__ . "/_guard.php";

try {
    $filieres = $pdo->query("SELECT id, nom FROM filiere ORDER BY nom")->fetchAll(PDO::FETCH_ASSOC);
    $matieres = $pdo->query("SELECT id, nom, filiere_id FROM matiere ORDER BY nom")->fetchAll(PDO::FETCH_ASSOC);

    reponse(true, '', [
        "filieres" => $filieres,
        "matieres" => $matieres,
        "admin_filiere_id" => isset($_SESSION['filiere_id']) ? (int)$_SESSION['filiere_id'] : null
    ]);
} catch (PDOException $e) {
    error_log("options.php: " . $e->getMessage());
    reponse(false, "Erreur technique.", [], 500);
}
