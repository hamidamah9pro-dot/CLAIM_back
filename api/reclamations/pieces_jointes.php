<?php
/**
 * Pièces jointes multiples d'une réclamation.
 *
 * Dans la colonne reclamation.fichiers, les noms de fichiers sont séparés par une virgule :
 *   "rec_65f1a2b3c4d5e_1790803597_0.jpg,rec_65f1a2b3c4d5e_1790803597_1.pdf"
 * Les anciennes lignes (un seul nom, sans virgule) restent valides telles quelles.
 */

const PJ_MAX_FICHIERS = 5;                 // nombre maximum de pièces jointes par réclamation
const PJ_REGEX_NOM    = '/^rec_[A-Za-z0-9_]+\.(jpg|jpeg|png|pdf)$/i';

/** Transforme la valeur de la colonne en tableau de noms de fichiers valides. */
function pjListe($valeur): array {
    if (!is_string($valeur) || trim($valeur) === '') { return []; }
    $noms = [];
    foreach (explode(',', $valeur) as $nom) {
        $nom = trim($nom);
        if ($nom !== '' && preg_match(PJ_REGEX_NOM, $nom)) { $noms[] = $nom; }
    }
    return $noms;
}

/** Transforme un tableau de noms en valeur à stocker dans la colonne. */
function pjChaine(array $noms): string {
    return implode(',', $noms);
}

/**
 * Remet $_FILES['fichiers'] sous une forme uniforme, que le champ soit envoyé
 * comme "fichiers" (un seul fichier) ou "fichiers[]" (plusieurs).
 * @return array<int, array{name:string,tmp_name:string,error:int,size:int}>
 */
function pjFichiersEnvoyes(string $champ = 'fichiers'): array {
    if (!isset($_FILES[$champ])) { return []; }
    $f = $_FILES[$champ];
    $liste = [];
    if (is_array($f['name'])) {
        foreach ($f['name'] as $i => $nom) {
            $liste[] = [
                'name'     => (string)$nom,
                'tmp_name' => (string)$f['tmp_name'][$i],
                'error'    => (int)$f['error'][$i],
                'size'     => (int)$f['size'][$i],
            ];
        }
    } else {
        $liste[] = [
            'name' => (string)$f['name'], 'tmp_name' => (string)$f['tmp_name'],
            'error' => (int)$f['error'],  'size' => (int)$f['size'],
        ];
    }
    // On ignore les champs vides (aucun fichier choisi)
    return array_values(array_filter($liste, fn($x) => $x['error'] !== UPLOAD_ERR_NO_FILE));
}
