<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');
if (function_exists('mb_internal_encoding')) mb_internal_encoding('UTF-8');

define('BASE_DIR', dirname(__DIR__));
define('STORAGE_DIR', BASE_DIR . '/storage');
define('UPLOAD_DIR', STORAGE_DIR . '/uploads');

foreach ([STORAGE_DIR, UPLOAD_DIR, STORAGE_DIR . '/locks'] as $d) {
    if (!is_dir($d)) @mkdir($d, 0775, true);
}

$GLOBALS['E_CONFIG'] = require (getenv('ESETARA_CONFIG') ?: BASE_DIR . '/config.php');

function cfg(string $key, $default = null)
{
    $v = $GLOBALS['E_CONFIG'][$key] ?? null;
    return ($v === null || $v === '') ? $default : $v;
}

function now_ms(): int { return (int)round(microtime(true) * 1000); }

// ---------------- Database ----------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $driver = cfg('db_driver', 'mysql');
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    try {
        if ($driver === 'sqlite') {
            $pdo = new PDO('sqlite:' . STORAGE_DIR . '/data.sqlite', null, null, $opts);
            $pdo->exec('PRAGMA journal_mode=WAL');
            $pdo->exec('PRAGMA busy_timeout=5000');
        } else {
            $host = (string)cfg('db_host', 'localhost');
            $name = preg_replace('/[^A-Za-z0-9_]/', '', (string)cfg('db_name', 'e_setara'));
            $user = (string)cfg('db_user', 'root');
            $pass = (string)cfg('db_pass', '');
            // 'localhost' kadang ditolak MariaDB (error 1130); coba juga 127.0.0.1 sebagai cadangan.
            $hosts = [$host];
            if ($host === 'localhost') $hosts[] = '127.0.0.1';
            $lastErr = null;
            foreach ($hosts as $h) {
                try {
                    $pdo = mysql_open($h, $name, $user, $pass, $opts);
                    break;
                } catch (PDOException $e) {
                    $lastErr = $e;
                }
            }
            if (!$pdo) throw $lastErr;
        }
    } catch (Throwable $e) {
        error_log('E-SETARA DB: ' . $e->getMessage());
        throw new RuntimeException(
            'Tidak dapat terhubung ke database (' . $driver . '). Pastikan MySQL di XAMPP sudah Start, dan ' .
            'db_host/db_name/db_user/db_pass di config.php benar. Alternatif: ubah db_driver menjadi \'sqlite\'. ' .
            'Detail: ' . $e->getMessage()
        );
    }
    migrate($pdo, $driver);
    return $pdo;
}

function mysql_open(string $host, string $name, string $user, string $pass, array $opts): PDO
{
    try {
        return new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, $opts);
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Unknown database') === false && strpos($e->getMessage(), '1049') === false) throw $e;
        // Database belum ada (XAMPP): buat otomatis
        $tmp = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass, $opts);
        $tmp->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        return new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, $opts);
    }
}

function migrate(PDO $pdo, string $driver): void
{
    try { $pdo->query('SELECT 1 FROM faq LIMIT 1'); return; } catch (Throwable $e) { /* belum ada */ }

    $sqlite = $driver === 'sqlite';
    $ai  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $big = $sqlite ? 'INTEGER' : 'BIGINT';
    $tail = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $pdo->exec("CREATE TABLE IF NOT EXISTS sessions(
        phone VARCHAR(32) PRIMARY KEY, state VARCHAR(20), data TEXT, updated_at $big)$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS requests(
        id $ai, reg_no VARCHAR(32) UNIQUE, phone VARCHAR(32), service VARCHAR(100), name VARCHAR(150),
        nik VARCHAR(20), address TEXT, kecamatan VARCHAR(60), hp VARCHAR(32), detail TEXT,
        status VARCHAR(40) DEFAULT 'Diterima', note TEXT, created_at $big, updated_at $big)$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS documents(
        id $ai, reg_no VARCHAR(32), file VARCHAR(100), mime VARCHAR(80), filename VARCHAR(200), created_at $big)$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS complaints(
        id $ai, ticket_no VARCHAR(32) UNIQUE, phone VARCHAR(32), name VARCHAR(150), kecamatan VARCHAR(60),
        text TEXT, status VARCHAR(40) DEFAULT 'Baru', note TEXT, created_at $big, updated_at $big)$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS messages(
        id $ai, phone VARCHAR(32), direction VARCHAR(4), body TEXT, created_at $big" .
        ($sqlite ? '' : ', KEY idx_messages_phone (phone, id)') . ")$tail");
    if ($sqlite) $pdo->exec('CREATE INDEX IF NOT EXISTS idx_messages_phone ON messages(phone, id)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings(k VARCHAR(60) PRIMARY KEY, v TEXT)$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS seen_messages(id VARCHAR(128) PRIMARY KEY, seen_at $big)$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS faq(id $ai, keywords VARCHAR(300), answer TEXT)$tail");

    $n = (int)$pdo->query('SELECT COUNT(*) FROM faq')->fetchColumn();
    if ($n === 0) {
        $ins = $pdo->prepare('INSERT INTO faq(keywords, answer) VALUES(?, ?)');
        foreach (content()['faqSeed'] as $f) $ins->execute([$f['keywords'], $f['answer']]);
    }
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function rows(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function row(string $sql, array $params = []): ?array { $r = q($sql, $params)->fetch(); return $r ?: null; }
function val(string $sql, array $params = []) { return q($sql, $params)->fetchColumn(); }

function get_setting(string $key, $default = null)
{
    $r = row('SELECT v FROM settings WHERE k=?', [$key]);
    return $r ? $r['v'] : $default;
}
function set_setting(string $key, $value): void
{
    q('REPLACE INTO settings(k, v) VALUES(?, ?)', [$key, (string)$value]);
}
function log_msg(string $phone, string $direction, string $body): void
{
    q('INSERT INTO messages(phone, direction, body, created_at) VALUES(?,?,?,?)',
        [$phone, $direction, mb_substr($body, 0, 4000), now_ms()]);
}

// ---------------- Util umum ----------------
function content(): array
{
    static $c = null;
    if ($c === null) $c = require __DIR__ . '/content.php';
    return $c;
}

function secret_key(): string
{
    static $k = null;
    if ($k !== null) return $k;
    $fromCfg = cfg('session_secret');
    if ($fromCfg) return $k = (string)$fromCfg;
    $f = STORAGE_DIR . '/secret.key';
    if (!is_file($f)) file_put_contents($f, bin2hex(random_bytes(32)));
    return $k = trim((string)file_get_contents($f));
}

function with_phone_lock(string $phone, callable $fn)
{
    $fp = @fopen(STORAGE_DIR . '/locks/' . md5($phone) . '.lock', 'c');
    if ($fp) flock($fp, LOCK_EX);
    try {
        return $fn();
    } finally {
        if ($fp) { flock($fp, LOCK_UN); fclose($fp); }
    }
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
