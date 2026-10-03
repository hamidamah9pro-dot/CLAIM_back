<?php
require_once __DIR__ . "/_guard.php";

try {
    $sql = "SELECT m.id, m.nom, m.filiere_id, f.nom AS filiere,
                   (SELECT COUNT(*) FROM prof p        WHERE p.matiere_id = m.id) AS nb_profs,
                   (SELECT COUNT(*) FROM reclamation r WHERE r.matiere_id = m.id) AS nb_reclamations
            FROM matiere m
            JOIN filiere f ON f.id = m.filiere_id
            ORDER BY m.nom";
    reponse(true, '', ["matieres" => $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)]);
} catch (PDOException $e) {
    error_log("list_matieres.php: " . $e->getMessage());
    reponse(false, "Erreur technique.", [], 500);
}
