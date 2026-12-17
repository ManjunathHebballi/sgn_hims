<?php
/**
 * Diagnosis search for the OP treatment "Diagnosis" dropdown (select2 AJAX).
 *
 * `icd_codes` holds 70,000+ rows, too many to render as <option>s, so the
 * dropdown asks this endpoint as the clinician types. The option value is the
 * `details` text, the same value optreatment.php has always saved and that
 * addOTTreat::ensureLookup() matches on.
 *
 * GET q=<text>  ->  {"results":[{"id":"<details>","text":"<code> - <details>"}, ...]}
 */
require_once(__DIR__ . '/model/session_config.php');
require_once(__DIR__ . '/model/dbconnect.php');

header('Content-Type: application/json; charset=utf-8');

$q = trim((string) ($_GET['q'] ?? ''));
if (strlen($q) < 2) {
    echo json_encode(['results' => []]);
    exit;
}

$newlogin = new userlogin;
$con = $newlogin->dbconnect(); // redirects to login when there is no session

// Escape LIKE wildcards so a typed % or _ is matched literally.
$like = '%' . addcslashes($q, '%_\\') . '%';
$prefix = addcslashes($q, '%_\\') . '%';

// Code-prefix matches first (typing "J18" lists J18.x), then by text.
$stmt = $con->prepare(
    "SELECT TRIM(`code`) AS code, TRIM(`details`) AS details
       FROM `icd_codes`
      WHERE `details` LIKE ? OR `code` LIKE ?
      ORDER BY (`code` LIKE ?) DESC, CHAR_LENGTH(`details`), `details`
      LIMIT 50"
);
if (!$stmt) {
    error_log('icd_search prepare failed: ' . $con->error);
    echo json_encode(['results' => []]);
    exit;
}
$stmt->bind_param('sss', $like, $prefix, $prefix);
$stmt->execute();
$res = $stmt->get_result();

$results = [];
$seen = [];
while ($row = $res->fetch_assoc()) {
    $details = (string) $row['details'];
    $key = strtolower($details);
    if ($details === '' || isset($seen[$key])) {
        continue;
    }
    $seen[$key] = true;
    $code = (string) $row['code'];
    $results[] = [
        'id'   => $details,
        'text' => $code !== '' ? $code . ' - ' . $details : $details,
    ];
}

echo json_encode(['results' => $results]);
