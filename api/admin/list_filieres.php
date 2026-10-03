<?php
require_once __DIR__ . "/_guard.php";

try {
    $sql = "SELECT f.id, f.nom,
                   (SELECT COUNT(*) FROM matiere m       WHERE m.filiere_id = f.id) AS nb_matieres,
                   (SELECT COUNT(*) FROM utilisateurs u  WHERE u.filiere_id = f.id) AS nb_etudiants,
                   (SELECT COUNT(*) FROM prof p          WHERE p.filiere_id = f.id) AS nb_profs
            FROM filiere f
            ORDER BY f.nom";
    reponse(true, '', ["filieres" => $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)]);
} catch (PDOException $e) {
    error_log("list_filieres.php: " . $e->getMessage());
    reponse(false, "Erreur technique.", [], 500);
}
