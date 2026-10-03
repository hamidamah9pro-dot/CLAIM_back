<?php
require_once __DIR__ . "/_guard.php";
$d = lireDonnees();

$id     = entierPositif($d['id'] ?? null, "Le professeur");
$nom    = majuscules(champ($d, 'nom', 100, "Le nom"));
$prenom = majuscules(champ($d, 'prenom', 100, "Le prénom"));
$email  = mb_strtolower(champ($d, 'email', 150, "L'email"), 'UTF-8');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    reponse(false, "L'email n'est pas valide.", [], 400);
}

// Mot de passe facultatif : vide = on conserve l'ancien
$password = $d['password'] ?? '';
if (!is_string($password)) {
    reponse(false, "Mot de passe invalide.", [], 400);
}
if ($password !== '') {
    if (strlen($password) < 8) {
        reponse(false, "Le mot de passe doit contenir au moins 8 caractères.", [], 400);
    }
    if (strlen($password) > 72) {
        reponse(false, "Le mot de passe est trop long (72 caractères maximum).", [], 400);
    }
}

$niveau  = choisirNiveau($d);
$filiere = entierPositif($d['filiere_id'] ?? null, "La filière");
$matiere = entierPositif($d['matiere_id'] ?? null, "La matière");

try {
    if (!existe($pdo, "SELECT 1 FROM prof WHERE id = ?", [$id])) {
        reponse(false, "Professeur introuvable.", [], 404);
    }
    if (!existe($pdo, "SELECT 1 FROM filiere WHERE id = ?", [$filiere])) {
        reponse(false, "Cette filière n'existe pas.", [], 400);
    }
    if (!existe($pdo, "SELECT 1 FROM matiere WHERE id = ? AND filiere_id = ?", [$matiere, $filiere])) {
        reponse(false, "Cette matière n'appartient pas à la filière choisie.", [], 400);
    }
    if (existe($pdo, "SELECT 1 FROM prof WHERE LOWER(email) = ? AND id <> ?", [$email, $id])) {
        reponse(false, "Un professeur utilise déjà cet email.", [], 409);
    }

    if ($password !== '') {
        $stmt = $pdo->prepare(
            "UPDATE prof SET nom = ?, prenom = ?, email = ?, password = ?, niveau = ?, filiere_id = ?, matiere_id = ? WHERE id = ?"
        );
        $stmt->execute([$nom, $prenom, $email, password_hash($password, PASSWORD_DEFAULT), $niveau, $filiere, $matiere, $id]);
    } else {
        $stmt = $pdo->prepare(
            "UPDATE prof SET nom = ?, prenom = ?, email = ?, niveau = ?, filiere_id = ?, matiere_id = ? WHERE id = ?"
        );
        $stmt->execute([$nom, $prenom, $email, $niveau, $filiere, $matiere, $id]);
    }

    reponse(true, "Professeur modifié : $nom $prenom ($email).");
} catch (PDOException $e) {
    if (estDoublon($e)) {
        reponse(false, "Un professeur utilise déjà cet email.", [], 409);
    }
    error_log("update_prof.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la modification.", [], 500);
}
