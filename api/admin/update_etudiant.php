<?php
require_once __DIR__ . "/_guard.php";
$d = lireDonnees();

$id        = entierPositif($d['id'] ?? null, "L'étudiant");
$nom       = majuscules(champ($d, 'nom', 100, "Le nom"));
$prenom    = majuscules(champ($d, 'prenom', 100, "Le prénom"));
$matricule = majuscules(champ($d, 'matricule', 50, "Le matricule"));
$email     = mb_strtolower(champ($d, 'email', 225, "L'email"), 'UTF-8');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    reponse(false, "L'email n'est pas valide.", [], 400);
}
$niveau  = choisirNiveau($d);
$filiere = entierPositif($d['filiere_id'] ?? null, "La filière");

try {
    if (!existe($pdo, "SELECT 1 FROM utilisateurs WHERE id = ?", [$id])) {
        reponse(false, "Étudiant introuvable.", [], 404);
    }
    if (!existe($pdo, "SELECT 1 FROM filiere WHERE id = ?", [$filiere])) {
        reponse(false, "Cette filière n'existe pas.", [], 400);
    }
    if (existe($pdo, "SELECT 1 FROM utilisateurs WHERE matricule = ? AND id <> ?", [$matricule, $id])) {
        reponse(false, "Ce matricule existe déjà.", [], 409);
    }

    $stmt = $pdo->prepare(
        "UPDATE utilisateurs SET nom = ?, prenom = ?, matricule = ?, niveau = ?, email = ?, filiere_id = ? WHERE id = ?"
    );
    $stmt->execute([$nom, $prenom, $matricule, $niveau, $email, $filiere, $id]);

    reponse(true, "Étudiant modifié : $nom $prenom ($matricule).");
} catch (PDOException $e) {
    if (estDoublon($e)) {
        reponse(false, "Ce matricule existe déjà.", [], 409);
    }
    error_log("update_etudiant.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la modification.", [], 500);
}
