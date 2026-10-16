-- Migration : plusieurs pièces jointes par réclamation
-- La colonne "fichiers" contenait un seul nom (varchar(50)). Elle contient maintenant
-- un ou plusieurs noms séparés par des virgules. Les anciennes lignes restent valides.

-- ===== Supabase / PostgreSQL (SQL Editor) =====
ALTER TABLE reclamation ALTER COLUMN fichiers TYPE text;

-- ===== MySQL / MariaDB (base locale Docker) — à utiliser à la place de la ligne ci-dessus =====
-- ALTER TABLE reclamation MODIFY fichiers TEXT NOT NULL;
