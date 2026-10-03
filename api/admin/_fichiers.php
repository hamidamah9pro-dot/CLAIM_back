<?php
// Suppression (au mieux) des pièces jointes d'un bucket Supabase quand des réclamations sont supprimées.
require_once __DIR__ . "/../reclamations/supabase_storage.php";

/** @param string[] $noms noms de fichiers (colonne reclamation.fichiers) */
function supprimerFichiers(array $noms): void {
    foreach ($noms as $nom) {
        if (is_string($nom) && preg_match('/^rec_[A-Za-z0-9_]+\.(jpg|jpeg|png|pdf)$/i', $nom)) {
            deleteFromSupabaseStorage($nom);
        }
    }
}
