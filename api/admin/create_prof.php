<?php
require_once __DIR__ . "/_guard.php";
$d = lireDonnees();

$nom    = majuscules(champ($d, 'nom', 100, "Le nom"));
$prenom = majuscules(champ($d, 'prenom', 100, "Le prénom"));
$email  = mb_strtolower(champ($d, 'email', 150, "L'email"), 'UTF-8');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    reponse(false, "L'email n'est pas valide.", [], 400);
}

$password = $d['password'] ?? '';
if (!is_string($password) || strlen($password) < 8) {
    reponse(false, "Le mot de passe doit contenir au moins 8 caractères.", [], 400);
}
if (strlen($password) > 72) {
    reponse(false, "Le mot de passe est trop long (72 caractères maximum).", [], 400);
}

$niveau  = choisirNiveau($d);
$filiere = entierPositif($d['filiere_id'] ?? null, "La filière");
$matiere = entierPositif($d['matiere_id'] ?? null, "La matière");

try {
    if (!existe($pdo, "SELECT 1 FROM filiere WHERE id = ?", [$filiere])) {
        reponse(false, "Cette filière n'existe pas.", [], 400);
    }
    if (!existe($pdo, "SELECT 1 FROM matiere WHERE id = ? AND filiere_id = ?", [$matiere, $filiere])) {
        reponse(false, "Cette matière n'appartient pas à la filière choisie.", [], 400);
    }
    if (existe($pdo, "SELECT 1 FROM prof WHERE LOWER(email) = ?", [$email])) {
        reponse(false, "Un professeur utilise déjà cet email.", [], 409);
    }

    // Le mot de passe est stocké haché (login_prof.php accepte les mots de passe hachés)
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        "INSERT INTO prof (nom, prenom, email, password, niveau, filiere_id, matiere_id) VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([$nom, $prenom, $email, $hash, $niveau, $filiere, $matiere]);

    reponse(true, "Professeur créé : $nom $prenom ($email).");
} catch (PDOException $e) {
    if (estDoublon($e)) {
        reponse(false, "Un professeur utilise déjà cet email.", [], 409);
    }
    error_log("create_prof.php: " . $e->getMessage());
    reponse(false, "Erreur technique lors de la création.", [], 500);
}
