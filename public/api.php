<?php
// API untuk dashboard admin & simulator. Pemanggilan: api.php?r=<rute>
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/wa.php';
require __DIR__ . '/../app/ai.php';
require __DIR__ . '/../app/stats.php';
require __DIR__ . '/../app/bot.php';

set_exception_handler(function (Throwable $e) {
    error_log('E-SETARA API: ' . $e->getMessage());
    $msg = $e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kesalahan di server.';
    json_out(['error' => $msg], 500);
});

$route = trim((string)($_GET['r'] ?? ''), '/');
$parts = $route === '' ? [] : explode('/', $route);
$method = $_SERVER['REQUEST_METHOD'];
$body = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($body)) $body = [];

function make_token(): string
{
    $exp = (string)((time() + 12 * 3600) * 1000);
    return $exp . '.' . hash_hmac('sha256', $exp, secret_key());
}
function token_valid(string $tok): bool
{
    $p = explode('.', $tok);
    if (count($p) !== 2 || !ctype_digit($p[0])) return false;
    return hash_equals(hash_hmac('sha256', $p[0], secret_key()), $p[1]) && (int)$p[0] > now_ms();
}
function require_auth(): void
{
    // Header khusus dipakai karena sebagian hosting (cPanel/FastCGI) membuang header Authorization.
    $tok = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
    if (!token_valid((string)$tok)) json_out(['error' => 'unauthorized'], 401);
}

// ---------- Cek server ----------
if ($route === 'healthz') {
    db();
    header('Content-Type: text/plain');
    echo 'ok';
    exit;
}

// ---------- Simulator (tanpa WhatsApp, hanya untuk uji) ----------
if ($route === 'simulate' && $method === 'POST') {
    if (!cfg('enable_simulator', false)) json_out(['error' => 'Simulator dimatikan (enable_simulator di config.php)'], 403);
    $phone = preg_replace('/\D/', '', (string)($body['from'] ?? '')) ?: '6280000000000';
    $type = (string)($body['type'] ?? 'text');
    if (!in_array($type, ['text', 'image', 'document'], true)) $type = 'text';
    $msg = ['type' => $type, 'text' => (string)($body['text'] ?? ''), 'filename' => $body['filename'] ?? null, 'mime' => $body['mime'] ?? null];
    $replies = [];
    process_incoming($phone, $msg, function ($to, $text) use (&$replies) {
        log_msg($to, 'out', $text);
        $replies[] = $text;
    });
    json_out(['replies' => $replies]);
}

// ---------- Login admin ----------
if ($route === 'admin/login' && $method === 'POST') {
    $file = STORAGE_DIR . '/login_attempts.json';
    $all = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
    $a = $all[$ip] ?? ['n' => 0, 't' => time()];
    if (time() - $a['t'] > 900) $a = ['n' => 0, 't' => time()];
    if ($a['n'] >= 8) json_out(['error' => 'Terlalu banyak percobaan. Coba lagi 15 menit lagi.'], 429);
    $given = (string)($body['password'] ?? '');
    if (!hash_equals((string)cfg('admin_password', 'admin123'), $given)) {
        $a['n']++;
        $all[$ip] = $a;
        @file_put_contents($file, json_encode($all), LOCK_EX);
        json_out(['error' => 'Password salah'], 401);
    }
    unset($all[$ip]);
    @file_put_contents($file, json_encode($all), LOCK_EX);
    json_out(['token' => make_token()]);
}

// ---------- API admin ----------
if (($parts[0] ?? '') !== 'admin') json_out(['error' => 'not found'], 404);
require_auth();
$res = $parts[1] ?? '';
$id = $parts[2] ?? null;
$sub = $parts[3] ?? null;
$c = content();

switch ($res) {
    case 'stats':
        json_out([
            'year' => year_now(),
            'spm' => stat_spm(),
            'byService' => stat_by_service(),
            'byKecamatan' => stat_by_kecamatan(),
            'byStatus' => stat_by_status(),
            'monthly' => stat_monthly(),
            'complaints' => stat_complaints(),
            'humanWaiting' => (int)val("SELECT COUNT(*) FROM sessions WHERE state='HUMAN'"),
            'statuses' => $c['statuses'],
            'complaintStatuses' => $c['complaintStatuses'],
            'defaultPassword' => cfg('admin_password', 'admin123') === 'admin123',
        ]);

    case 'requests':
        if ($method === 'GET') {
            $rs = rows('SELECT * FROM requests ORDER BY id DESC LIMIT 300');
            $docs = [];
            foreach (rows('SELECT id, reg_no, filename, mime, file FROM documents') as $d) {
                $docs[$d['reg_no']][] = ['id' => (int)$d['id'], 'filename' => $d['filename'], 'mime' => $d['mime'], 'has_file' => !empty($d['file'])];
            }
            foreach ($rs as &$r) $r['docs'] = $docs[$r['reg_no']] ?? [];
            unset($r);
            json_out($rs);
        }
        if ($method === 'PATCH' && $id) {
            $status = (string)($body['status'] ?? '');
            $note = ($body['note'] ?? '') !== '' ? (string)$body['note'] : null;
            if (!in_array($status, $c['statuses'], true)) json_out(['error' => 'status tidak valid'], 400);
            $r = row('SELECT * FROM requests WHERE id=?', [(int)$id]);
            if (!$r) json_out(['error' => 'tidak ditemukan'], 404);
            q('UPDATE requests SET status=?, note=?, updated_at=? WHERE id=?', [$status, $note, now_ms(), (int)$id]);
            if ($status !== $r['status'] || $note !== $r['note']) {
                wa_send_text($r['phone'], "Pembaruan permohonan *{$r['reg_no']}*\nStatus: *$status*" . ($note ? "\nKeterangan: $note" : '') . "\n\nKetik 0 untuk menu E-SETARA.");
            }
            json_out(['ok' => true]);
        }
        break;

    case 'complaints':
        if ($method === 'GET') json_out(rows('SELECT * FROM complaints ORDER BY id DESC LIMIT 300'));
        if ($method === 'PATCH' && $id) {
            $status = (string)($body['status'] ?? '');
            $note = ($body['note'] ?? '') !== '' ? (string)$body['note'] : null;
            if (!in_array($status, $c['complaintStatuses'], true)) json_out(['error' => 'status tidak valid'], 400);
            $r = row('SELECT * FROM complaints WHERE id=?', [(int)$id]);
            if (!$r) json_out(['error' => 'tidak ditemukan'], 404);
            q('UPDATE complaints SET status=?, note=?, updated_at=? WHERE id=?', [$status, $note, now_ms(), (int)$id]);
            wa_send_text($r['phone'], "Pembaruan pengaduan *{$r['ticket_no']}*\nStatus: *$status*" . ($note ? "\nKeterangan: $note" : '') . "\n\nKetik 0 untuk menu E-SETARA.");
            json_out(['ok' => true]);
        }
        break;

    case 'documents':
        if ($method === 'GET' && $id) {
            $d = row('SELECT * FROM documents WHERE id=?', [(int)$id]);
            $full = $d && $d['file'] ? UPLOAD_DIR . '/' . basename((string)$d['file']) : '';
            if (!$full || !is_file($full)) json_out(['error' => 'berkas tidak ada'], 404);
            $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
            header('Content-Type: ' . ($types[strtolower(pathinfo($full, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . filesize($full));
            readfile($full);
            exit;
        }
        break;

    case 'chats':
        if ($method === 'GET' && !$id) {
            json_out(rows("SELECT m.phone, m.id AS last_id, m.created_at AS last_at, m.body AS last_body,
                COALESCE((SELECT state FROM sessions s WHERE s.phone=m.phone), 'MENU') AS state
                FROM messages m WHERE m.id=(SELECT MAX(id) FROM messages WHERE phone=m.phone)
                ORDER BY m.id DESC LIMIT 100"));
        }
        $phone = preg_replace('/\D/', '', (string)$id);
        if ($method === 'GET' && $phone && !$sub) {
            $ms = rows('SELECT direction, body, created_at FROM messages WHERE phone=? ORDER BY id DESC LIMIT 200', [$phone]);
            json_out(array_reverse($ms));
        }
        if ($method === 'POST' && $phone && $sub === 'reply') {
            $text = trim((string)($body['text'] ?? ''));
            if ($text === '') json_out(['error' => 'kosong'], 400);
            wa_send_text($phone, $text);
            json_out(['ok' => true]);
        }
        if ($method === 'POST' && $phone && $sub === 'release') {
            save_session($phone, ['state' => 'MENU', 'data' => []]);
            wa_send_text($phone, 'Percakapan dengan petugas telah selesai. Ketik *0* untuk menu E-SETARA.');
            json_out(['ok' => true]);
        }
        break;

    case 'faq':
        if ($method === 'GET') json_out(rows('SELECT * FROM faq ORDER BY id'));
        if ($method === 'POST') {
            $k = trim((string)($body['keywords'] ?? ''));
            $a = trim((string)($body['answer'] ?? ''));
            if ($k === '' || $a === '') json_out(['error' => 'lengkapi data'], 400);
            q('INSERT INTO faq(keywords, answer) VALUES(?,?)', [mb_substr($k, 0, 300), mb_substr($a, 0, 2000)]);
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE' && $id) {
            q('DELETE FROM faq WHERE id=?', [(int)$id]);
            json_out(['ok' => true]);
        }
        break;

    case 'settings':
        if ($method === 'GET') json_out(['spm_target' => (int)get_setting('spm_target', cfg('spm_target', 0))]);
        if ($method === 'PUT') {
            $n = $body['spm_target'] ?? null;
            if (!is_numeric($n) || $n < 0) json_out(['error' => 'angka tidak valid'], 400);
            set_setting('spm_target', (int)round((float)$n));
            json_out(['ok' => true]);
        }
        break;
}
json_out(['error' => 'not found'], 404);
