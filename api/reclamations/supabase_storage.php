<?php
/**
 * Stockage des pièces jointes dans Supabase Storage (bucket).
 *
 * Variables d'environnement (Render > Environment) :
 *   SUPABASE_URL          ex. https://xxxxxxxx.supabase.co
 *   SUPABASE_BUCKET       nom du bucket (par défaut : reclamations)
 *   SUPABASE_SERVICE_KEY  clé SECRÈTE (service_role / sb_secret_...) — jamais dans le HTML ni sur GitHub
 */

function supabaseConfig() {
    $url = trim(getenv('SUPABASE_URL') ?: '');
    // Tolère un lien collé en entier (…/storage/v1/object/public/…) : on ne garde que https://xxx.supabase.co
    if (preg_match('#^(https?://[^/]+)#i', $url, $m)) { $url = $m[1]; }
    return [
        'url'    => rtrim($url, '/'),
        'bucket' => trim(getenv('SUPABASE_BUCKET') ?: '') ?: 'reclamations',
        // Accepte aussi les noms courants SUPABASE_SERVICE_ROLE_KEY / SUPABASE_SECRET_KEY / SUPABASE_KEY
        'key'    => trim(getenv('SUPABASE_SERVICE_KEY') ?: getenv('SUPABASE_SERVICE_ROLE_KEY')
                         ?: getenv('SUPABASE_SECRET_KEY') ?: getenv('SUPABASE_KEY') ?: ''),
    ];
}

function supabaseHeaders($key, array $extra = []) {
    $h = ["apikey: {$key}"];
    // Anciennes clés (JWT "eyJ...") : aussi en Bearer. Nouvelles clés "sb_secret_..." : apikey seul.
    if (strpos($key, 'eyJ') === 0) { $h[] = "Authorization: Bearer {$key}"; }
    return array_merge($h, $extra);
}

/** URL publique d'un fichier du bucket (bucket en mode "Public"). */
function supabasePublicUrl($fileName) {
    $c = supabaseConfig();
    return "{$c['url']}/storage/v1/object/public/{$c['bucket']}/" . rawurlencode($fileName);
}

/**
 * Envoie un fichier vers le bucket.
 * @return string|false URL publique en cas de succès, false sinon (détail dans les logs Render)
 */
function uploadToSupabaseStorage($filePath, $fileName, $mimeType) {
    $c = supabaseConfig();
    if ($c['url'] === '' || $c['key'] === '') {
        error_log("Supabase Storage: variable manquante ->"
            . ($c['url'] === '' ? " SUPABASE_URL" : "")
            . ($c['key'] === '' ? " SUPABASE_SERVICE_KEY" : ""));
        return false;
    }
    $data = @file_get_contents($filePath);
    if ($data === false) {
        error_log("Supabase Storage: fichier illisible ($filePath).");
        return false;
    }

    $ch = curl_init("{$c['url']}/storage/v1/object/{$c['bucket']}/" . rawurlencode($fileName));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_POSTFIELDS     => $data,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => supabaseHeaders($c['key'], [
            "Content-Type: {$mimeType}",
            "x-upsert: true",
        ]),
    ]);
    $response = curl_exec($ch);
    $code     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err      = curl_error($ch);
    curl_close($ch);

    if ($code === 200 || $code === 201) {
        return supabasePublicUrl($fileName);
    }
    error_log("Supabase Storage: upload refusé (HTTP $code) $err $response");
    return false;
}

/** Supprime un fichier du bucket (nettoyage si l'insertion en base échoue). */
function deleteFromSupabaseStorage($fileName) {
    $c = supabaseConfig();
    if ($c['url'] === '' || $c['key'] === '') { return false; }
    $ch = curl_init("{$c['url']}/storage/v1/object/{$c['bucket']}/" . rawurlencode($fileName));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'DELETE',
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => supabaseHeaders($c['key']),
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code === 200;
}
