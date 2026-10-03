<?php
// Garde commune des endpoints d'administration :
// session admin obligatoire, réponses JSON, validation des champs.
session_start();
require_once __DIR__ . "/../auth/cors.php";
require_once __DIR__ . "/../config/database.php";
header("Content-Type: application/json; charset=utf-8");

const NIVEAUX_AUTORISES = ['L1', 'L2', 'L3', 'BTS1', 'BTS2', 'M1', 'M2'];

function reponse(bool $succes, string $message = '', array $extra = [], int $code = 200): void {
    http_response_code($code);
    echo json_encode(array_merge(["success" => $succes, "message" => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['admin_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    reponse(false, "Accès refusé.", [], 403);
}

/** Lit le corps JSON d'une requête POST (le type JSON est exigé : protection contre les formulaires externes). */
function lireDonnees(): array {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        reponse(false, "Méthode non autorisée.", [], 405);
    }
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
        reponse(false, "Requête invalide.", [], 415);
    }
    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) {
        reponse(false, "Données invalides.", [], 400);
    }
    return $data;
}

/** Champ texte obligatoire : espaces nettoyés, longueur limitée. */
function champ(array $d, string $cle, int $max, string $libelle): string {
    $v = (isset($d[$cle]) && is_string($d[$cle])) ? trim(preg_replace('/\s+/u', ' ', $d[$cle])) : '';
    if ($v === '') {
        reponse(false, "$libelle est obligatoire.", [], 400);
    }
    if (mb_strlen($v, 'UTF-8') > $max) {
        reponse(false, "$libelle est trop long ($max caractères maximum).", [], 400);
    }
    return $v;
}

function majuscules(string $s): string {
    return mb_strtoupper($s, 'UTF-8');
}

function entierPositif($v, string $libelle): int {
    $ok = is_int($v) ? $v >= 1 : (is_string($v) && ctype_digit($v) && (int)$v >= 1);
    if (!$ok) {
        reponse(false, "$libelle est invalide.", [], 400);
    }
    return (int)$v;
}

function choisirNiveau(array $d): string {
    $n = isset($d['niveau']) && is_string($d['niveau']) ? trim($d['niveau']) : '';
    if (!in_array($n, NIVEAUX_AUTORISES, true)) {
        reponse(false, "Choisissez un niveau valide.", [], 400);
    }
    return $n;
}

function existe(PDO $pdo, string $sql, array $params): bool {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn() !== false;
}

/** Violation d'unicité (PostgreSQL : 23505, MySQL : 23000). */
function estDoublon(PDOException $e): bool {
    return in_array((string)$e->getCode(), ['23505', '23000'], true);
}
