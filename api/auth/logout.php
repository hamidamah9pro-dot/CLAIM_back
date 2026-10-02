<?php
session_start();
require_once "../auth/cors.php";

$role = $_SESSION['role'] ?? 'guest';
$_SESSION = array();

session_destroy();

if ($role === 'etudiant') {
    header("location: /hamid/index.html");
}
else{
    header("location: /hamid/index.html");
}

exit;
?>