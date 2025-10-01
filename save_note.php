<?php
// save_note.php
// Place in public_html/
// Set $VIEW_CODE and $EDIT_CODE to two different secrets (long random strings recommended).

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$NOTE_FILE = __DIR__ . '/note.json';

// ====== SET YOUR CODES HERE ======
$VIEW_CODE = 'kazeiumeozvch';
$EDIT_CODE = 'meowiukazelam';
// =================================

// helper
function resp($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Ensure note file exists
if (!file_exists($NOTE_FILE)) {
    @file_put_contents($NOTE_FILE, json_encode(['note' => '', 'updated' => null], JSON_UNESCAPED_UNICODE));
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    // GET supports optional ?view_code=... to return full content; otherwise returns locked=true and note empty
    $view_code = $_GET['view_code'] ?? '';
    $content = @file_get_contents($NOTE_FILE);
    if ($content === false) resp(['note' => '', 'updated' => null, 'locked' => true], 500);
    $json = json_decode($content, true);
    if (!is_array($json)) $json = ['note' => '', 'updated' => null];

    $allowed = ($view_code !== '' && hash_equals($view_code, $VIEW_CODE));

    if ($allowed) {
        resp(['note' => $json['note'] ?? '', 'updated' => $json['updated'] ?? null, 'locked' => false]);
    } else {
        // If note is empty, it's not really "locked" — but we keep locked:true to indicate viewing is restricted
        resp(['note' => '', 'updated' => $json['updated'] ?? null, 'locked' => true]);
    }
}

if ($method === 'POST') {
    // very light per-IP rate-limit for saves
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $tmp_dir = sys_get_temp_dir();
    $rate_file = $tmp_dir . '/note_rate_' . preg_replace('/[^a-z0-9._-]/i','', $ip);
    if (file_exists($rate_file) && (time() - (int)@file_get_contents($rate_file) < 2)) {
        resp(['error' => 'Too many requests. Try again shortly.'], 429);
    }

    $body = file_get_contents('php://input');
    $data = json_decode($body, true);
    if (!is_array($data)) resp(['error' => 'Invalid JSON body'], 400);

    // require edit code for saving
    if (!isset($data['edit_code']) || !hash_equals((string)$data['edit_code'], $EDIT_CODE)) {
        resp(['error' => 'Invalid edit code'], 403);
    }

    $noteText = isset($data['note']) ? (string)$data['note'] : '';
    if (mb_strlen($noteText) > 20000) resp(['error' => 'Note too long'], 400);

    $out = ['note' => $noteText, 'updated' => date(DATE_ATOM)];
    $json = json_encode($out, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    if ($json === false) resp(['error' => 'JSON encode error'], 500);

    // atomic write
    $tmp = $NOTE_FILE . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false) resp(['error' => 'Failed to write file'], 500);
    if (!rename($tmp, $NOTE_FILE)) {
        if (file_put_contents($NOTE_FILE, $json, LOCK_EX) === false) resp(['error' => 'Failed to write file'], 500);
    }

    // update rate file
    @file_put_contents($rate_file, (string)time());

    resp(['success' => true, 'note' => $out['note'], 'updated' => $out['updated']]);
}

// fallback
resp(['error' => 'Method not allowed'], 405);
