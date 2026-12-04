<?php
// Analyse d'un relevé bancaire (photo, scan ou PDF) par Claude.
// POST releve-ia.php + X-Code/X-Jeton (droit « compta »)
//   {data: base64, type: image/jpeg|image/png|image/webp|application/pdf, nom, compte, postesRecette[], postesDepense[]}
// -> {ok, releve: {banque, compte, debut, fin, soldeInitial, soldeFinal, operations: [{date, libelle, debit, credit, poste, reglement}]}}
// La clé Claude est gardée sur le serveur (réglages protégés) et n'est jamais envoyée au navigateur.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function out($code, $arr) { http_response_code($code); echo json_encode($arr, JSON_UNESCAPED_UNICODE); exit; }
$cfgFile = __DIR__ . '/config-site.php';
if (!is_file($cfgFile)) out(500, ['ok' => false, 'error' => 'Fichier config-site.php absent sur le serveur.']);
$cfg = require $cfgFile;
require __DIR__ . '/reglages-lib.php';
$qui = lyre_bureau($cfg);
if (!$qui) { sleep(1); out(401, ['ok' => false, 'error' => 'Accès refusé : reconnectez-vous.']); }
if (!lyre_droit($qui, 'compta')) out(403, ['ok' => false, 'error' => 'Votre compte n’a pas accès à la comptabilité.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['ok' => false, 'error' => 'Méthode non prise en charge.']);
$key = lyre_claude_saved();
if ($key === '') out(400, ['ok' => false, 'nokey' => true, 'error' => 'Aucune clé Claude enregistrée : ajoutez-la d’abord (Comptabilité › Comptes bancaires).']);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) out(400, ['ok' => false, 'error' => 'Requête illisible.']);
$type = (string)($in['type'] ?? '');
$data = preg_replace('/\s+/', '', (string)($in['data'] ?? ''));
$types = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'];
if (!in_array($type, $types, true)) out(400, ['ok' => false, 'error' => 'Format non pris en charge : envoyez une photo (JPEG, PNG) ou un PDF.']);
if ($data === '' || strlen($data) > 30 * 1024 * 1024) out(400, ['ok' => false, 'error' => 'Fichier vide ou trop lourd (30 Mo maximum).']);
$liste = function ($v) { return implode(', ', array_slice(array_map(function ($x) { return lyre_txt($x, 60); }, array_filter((array)$v, 'is_string')), 0, 40)); };
$postesR = $liste($in['postesRecette'] ?? []);
$postesD = $liste($in['postesDepense'] ?? []);
$compte = lyre_txt($in['compte'] ?? '', 80);

$schema = [
  'type' => 'object', 'additionalProperties' => false,
  'required' => ['lisible', 'remarque', 'banque', 'compte', 'debut', 'fin', 'soldeInitial', 'soldeFinal', 'operations'],
  'properties' => [
    'lisible' => ['type' => 'boolean'],
    'remarque' => ['type' => 'string'],
    'banque' => ['type' => 'string'],
    'compte' => ['type' => 'string'],
    'debut' => ['type' => 'string'],
    'fin' => ['type' => 'string'],
    'soldeInitial' => ['type' => 'string'],
    'soldeFinal' => ['type' => 'string'],
    'operations' => ['type' => 'array', 'items' => [
      'type' => 'object', 'additionalProperties' => false,
      'required' => ['date', 'libelle', 'debit', 'credit', 'poste', 'reglement'],
      'properties' => [
        'date' => ['type' => 'string'], 'libelle' => ['type' => 'string'],
        'debit' => ['type' => 'number'], 'credit' => ['type' => 'number'],
        'poste' => ['type' => 'string'], 'reglement' => ['type' => 'string'],
      ],
    ]],
  ],
];
$consigne = "Voici un relevé de compte bancaire d'une association de musique (La Lyre Léréenne)" . ($compte !== '' ? ", compte « $compte »" : '') . ".\n"
  . "Lis toutes les opérations du relevé, ligne par ligne, sans en oublier ni en inventer.\n"
  . "- date : date de l'opération au format jj/mm/aaaa (si l'année n'est pas écrite, déduis-la de la période du relevé).\n"
  . "- libelle : le libellé tel qu'il est écrit, sur une ligne.\n"
  . "- debit / credit : montant positif en euros dans la bonne colonne, 0 dans l'autre.\n"
  . "- reglement : un mot parmi chèque, virement, carte, prélèvement, espèces (remise d'espèces), frais.\n"
  . "- poste : pour un crédit, choisis parmi : $postesR ; pour un débit, parmi : $postesD. Si rien ne convient, écris « À affecter ».\n"
  . "- debut / fin : période du relevé (jj/mm/aaaa) ; soldeInitial / soldeFinal : soldes indiqués (ex. 1234.56, négatif si débiteur), chaîne vide s'ils n'apparaissent pas.\n"
  . "- banque, compte : nom de la banque et intitulé ou numéro partiel du compte (4 derniers chiffres au plus).\n"
  . "N'inclus pas les lignes de solde, de total ou de report comme opérations.\n"
  . "Si le document n'est pas un relevé bancaire ou est illisible, mets lisible à false, explique en une phrase dans remarque, et laisse operations vide. Sinon, remarque peut signaler un doute (ligne coupée, montant peu lisible), ou rester vide.";
$bloc = $type === 'application/pdf'
  ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $data]]
  : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $type, 'data' => $data]];
$req = [
  'model' => 'claude-opus-5-5',
  'max_tokens' => 16000,
  'output_config' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
  'messages' => [['role' => 'user', 'content' => [$bloc, ['type' => 'text', 'text' => $consigne]]]],
];
@set_time_limit(300);
// Repli automatique sur un autre modèle si le premier décline la demande.
[$code, $j] = lyre_claude_http($key, 'POST', '/v1/messages', $req + ['fallbacks' => 'default'], 'server-side-fallback-2026-07-01', 280);
if ($code === 400 && is_array($j) && preg_match('/fallback/i', (string)($j['error']['message'] ?? ''))) [$code, $j] = lyre_claude_http($key, 'POST', '/v1/messages', $req, '', 280);
$msg = is_array($j) ? (string)($j['error']['message'] ?? '') : '';
if ($code === 0) out(504, ['ok' => false, 'error' => 'Claude n’a pas répondu à temps. Réessayez, ou envoyez une page à la fois.']);
if ($code === 401 || $code === 403) out(400, ['ok' => false, 'error' => 'La clé Claude enregistrée est refusée : remplacez-la.']);
if ($code === 429 || $code === 529) out(503, ['ok' => false, 'error' => 'Claude est très sollicité en ce moment : réessayez dans une minute.']);
if ($code === 413) out(400, ['ok' => false, 'error' => 'Fichier trop lourd pour l’analyse : envoyez une photo plus légère ou une page à la fois.']);
if ($code < 200 || $code >= 300) out(502, ['ok' => false, 'error' => 'Erreur de l’analyse (code ' . $code . ')' . ($msg !== '' ? ' : « ' . $msg . ' »' : '') . '.']);
$stop = (string)($j['stop_reason'] ?? '');
if ($stop === 'refusal') out(422, ['ok' => false, 'error' => 'Claude a refusé d’analyser ce document.']);
if ($stop === 'max_tokens') out(422, ['ok' => false, 'error' => 'Relevé trop long pour une seule analyse : envoyez-le en plusieurs pages.']);
$txt = '';
foreach ((array)($j['content'] ?? []) as $b) if (($b['type'] ?? '') === 'text') $txt .= (string)$b['text'];
$r = json_decode($txt, true);
if (!is_array($r) || !isset($r['operations']) || !is_array($r['operations'])) out(502, ['ok' => false, 'error' => 'Réponse de l’analyse illisible : réessayez.']);
$ops = [];
foreach ($r['operations'] as $o) {
  if (!is_array($o)) continue;
  $ops[] = ['date' => lyre_txt($o['date'] ?? '', 12), 'libelle' => lyre_txt($o['libelle'] ?? '', 160),
    'debit' => round(abs((float)($o['debit'] ?? 0)), 2), 'credit' => round(abs((float)($o['credit'] ?? 0)), 2),
    'poste' => lyre_txt($o['poste'] ?? '', 60), 'reglement' => lyre_txt($o['reglement'] ?? '', 30)];
}
out(200, ['ok' => true, 'releve' => [
  'lisible' => !empty($r['lisible']), 'remarque' => lyre_txt($r['remarque'] ?? '', 300),
  'banque' => lyre_txt($r['banque'] ?? '', 80), 'compte' => lyre_txt($r['compte'] ?? '', 80),
  'debut' => lyre_txt($r['debut'] ?? '', 12), 'fin' => lyre_txt($r['fin'] ?? '', 12),
  'soldeInitial' => lyre_txt($r['soldeInitial'] ?? '', 20), 'soldeFinal' => lyre_txt($r['soldeFinal'] ?? '', 20),
  'operations' => $ops,
], 'modele' => (string)($j['model'] ?? '')]);
