<?php
// Suppression (au mieux) des pièces jointes d'un bucket Supabase quand des réclamations sont supprimées.
require_once __DIR__ . "/../reclamations/supabase_storage.php";
require_once __DIR__ . "/../reclamations/pieces_jointes.php";

/**
 * @param string[] $valeurs contenu de la colonne reclamation.fichiers (un nom, ou plusieurs séparés par des virgules)
 */
function supprimerFichiers(array $valeurs): void {
    foreach ($valeurs as $valeur) {
        foreach (pjListe($valeur) as $nom) {
            deleteFromSupabaseStorage($nom);
        }
    }
}
