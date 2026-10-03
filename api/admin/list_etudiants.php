<?php
require_once __DIR__ . "/_guard.php";

try {
    $sql = "SELECT u.id, u.nom, u.prenom, u.matricule, u.email, u.niveau, u.filiere_id,
                   f.nom AS filiere,
                   (SELECT COUNT(*) FROM reclamation r WHERE r.utilisateur_id = u.id) AS nb_reclamations
            FROM utilisateurs u
            JOIN filiere f ON f.id = u.filiere_id
            ORDER BY u.nom, u.prenom";
    reponse(true, '', ["etudiants" => $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)]);
} catch (PDOException $e) {
    error_log("list_etudiants.php: " . $e->getMessage());
    reponse(false, "Erreur technique.", [], 500);
}
