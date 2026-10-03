<?php
require_once __DIR__ . "/_guard.php";

try {
    // Le mot de passe n'est jamais renvoyé
    $sql = "SELECT p.id, p.nom, p.prenom, p.email, p.niveau, p.filiere_id, p.matiere_id,
                   f.nom AS filiere, m.nom AS matiere,
                   (SELECT COUNT(*) FROM reclamation r WHERE r.prof_id = p.id) AS nb_reclamations
            FROM prof p
            JOIN filiere f ON f.id = p.filiere_id
            JOIN matiere m ON m.id = p.matiere_id
            ORDER BY p.nom, p.prenom";
    reponse(true, '', ["profs" => $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)]);
} catch (PDOException $e) {
    error_log("list_profs.php: " . $e->getMessage());
    reponse(false, "Erreur technique.", [], 500);
}
