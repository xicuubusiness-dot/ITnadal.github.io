<?php
/*
 * Llibre de visites compartit de la felicitació de Nadal (per al teu servidor).
 * Puja aquest fitxer a la mateixa carpeta que index.html. Necessita PHP 7+ i
 * permís d'escriptura a la carpeta: les firmes es guarden a llibre-dades.php,
 * que no es pot llegir des del navegador (comença amb <?php exit; ?>).
 * Per esborrar una firma, edita llibre-dades.php i treu-ne l'entrada.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

const DADES = __DIR__ . '/llibre-dades.php';
const GUARDA = "<?php exit; ?>\n";
const MAX_FIRMES = 500;
const ESPERA_S = 20; // segons mínims entre firmes des de la mateixa IP

function retalla($s, $n) {
    $s = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$s)));
    return function_exists('mb_substr') ? mb_substr($s, 0, $n, 'UTF-8') : substr($s, 0, $n);
}
function llegeix($raw) {
    if (strpos($raw, GUARDA) === 0) $raw = substr($raw, strlen(GUARDA));
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}
function publica($llista) {
    $out = [];
    foreach ($llista as $e) $out[] = ['nom' => $e['nom'], 'msg' => $e['msg'], 't' => $e['t']];
    return json_encode($out, JSON_UNESCAPED_UNICODE);
}
function surt($codi, $err) { http_response_code($codi); echo json_encode(['error' => $err]); exit; }

$metode = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($metode === 'GET') {
    echo publica(is_file(DADES) ? llegeix((string)file_get_contents(DADES)) : []);
    exit;
}
if ($metode !== 'POST') surt(405, 'metode');

$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) surt(400, 'format');

$nom = retalla($in['nom'] ?? '', 30);
$msg = retalla($in['msg'] ?? '', 120);
if ($nom === '' || $msg === '') surt(400, 'buit');

$fp = fopen(DADES, 'c+');
if (!$fp) surt(500, 'disc');
flock($fp, LOCK_EX);
$llista = llegeix((string)stream_get_contents($fp));

// Camp trampa per a robots: si ve ple, fem veure que tot ha anat bé.
if (!empty($in['web'])) { flock($fp, LOCK_UN); fclose($fp); echo publica($llista); exit; }

$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . __FILE__);
$ara = (int) round(microtime(true) * 1000);
foreach ($llista as $e) {
    if (($e['ip'] ?? '') === $ip && $ara - (int)($e['t'] ?? 0) < ESPERA_S * 1000) {
        flock($fp, LOCK_UN); fclose($fp); surt(429, 'massa_rapid');
    }
}

$llista[] = ['nom' => $nom, 'msg' => $msg, 't' => $ara, 'ip' => $ip];
if (count($llista) > MAX_FIRMES) $llista = array_slice($llista, -MAX_FIRMES);

ftruncate($fp, 0);
rewind($fp);
fwrite($fp, GUARDA . json_encode($llista, JSON_UNESCAPED_UNICODE));
fflush($fp);
flock($fp, LOCK_UN);
fclose($fp);

echo publica($llista);
