<?php
/**
 * Novas Dating — Core Configuration & Helpers
 */

// ── Site Config ──────────────────────────────────────────────
define('SITE_NAME', getenv('SITE_NAME') ?: 'Novas Dating');
define('SITE_URL', getenv('SITE_URL') ?: 'https://yourdomain.com');
define('JWT_SECRET', getenv('JWT_SECRET') ?: '9f83d8f2398f3290eaf89f238923fa893289fa');
define('JWT_EXPIRE', getenv('JWT_EXPIRE') ?: 60 * 60 * 24 * 30);
define('UPLOAD_DIR',   __DIR__ . '/../uploads/');
define('UPLOAD_URL',   SITE_URL . '/uploads/');
define('MAX_PHOTOS',   getenv('MAX_PHOTOS') ?: 6);
define('MAX_FILE_MB',  getenv('MAX_FILE_MB') ?: 5);

// ── CORS ─────────────────────────────────────────────────────
// Restrict CORS for production
$allowedOrigins = [SITE_URL];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins)) {
    header('Access-Control-Allow-Origin: ' . $origin);
} else {
    header('Access-Control-Allow-Origin: ' . SITE_URL);
}
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

require_once __DIR__ . '/../database/init.php';

// ── Response Helpers ─────────────────────────────────────────
function ok(mixed $data = [], string $msg = 'Success', int $code = 200): never {
    http_response_code($code);
    echo json_encode(['success' => true, 'message' => $msg, 'data' => $data]);
    exit;
}
function fail(string $msg = 'Error', int $code = 400): never {
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $msg, 'data' => null]);
    exit;
}

// ── JWT ──────────────────────────────────────────────────────
function jwtEncode(array $payload): string {
    $header  = base64url(json_encode(['alg'=>'HS256','typ'=>'JWT']));
    $payload['exp'] = time() + JWT_EXPIRE;
    $payload['iat'] = time();
    $claims  = base64url(json_encode($payload));
    $sig     = base64url(hash_hmac('sha256', "$header.$claims", JWT_SECRET, true));
    return "$header.$claims.$sig";
}
function jwtDecode(string $token): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$header, $claims, $sig] = $parts;
    $expected = base64url(hash_hmac('sha256', "$header.$claims", JWT_SECRET, true));
    if (!hash_equals($expected, $sig)) return null;
    $data = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);
    if (!$data || $data['exp'] < time()) return null;
    return $data;
}
function base64url(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

// ── Auth Middleware ───────────────────────────────────────────
function requireAuth(): array {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!$auth) {
        $headers = getallheaders();
        $auth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    $token = str_replace('Bearer ', '', $auth);
    $payload = $token ? jwtDecode($token) : null;
    if (!$payload) fail('Unauthorized. Please sign in.', 401);

    $db   = getDB();
    $user = $db->prepare("SELECT * FROM users WHERE id = ?");
    $user->execute([$payload['id']]);
    $u = $user->fetch();
    if (!$u) fail('User not found.', 401);

    // update last seen & online
    $db->prepare("UPDATE users SET is_online=1, last_seen=datetime('now') WHERE id=?")->execute([$u['id']]);
    return $u;
}
function requireAdmin(): array {
    $user = requireAuth();
    if (!$user['is_admin']) fail('Admin access required.', 403);
    return $user;
}

// ── Input Helpers ─────────────────────────────────────────────
function body(): array {
    $raw = file_get_contents('php://input');
    return json_decode($raw, true) ?? [];
}
function param(string $key, mixed $default = null): mixed {
    return $_GET[$key] ?? $default;
}
function sanitize(string $s): string {
    return htmlspecialchars(strip_tags(trim($s)), ENT_QUOTES, 'UTF-8');
}

// ── File Upload ───────────────────────────────────────────────
function handleUpload(string $field, string $subdir = 'photos'): string {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK)
        fail('File upload error.');
    $file  = $_FILES[$field];
    $maxBytes = MAX_FILE_MB * 1024 * 1024;
    if ($file['size'] > $maxBytes) fail('File too large. Max ' . MAX_FILE_MB . 'MB.');
    $allowed = ['image/jpeg','image/png','image/webp','image/gif'];
    $mime    = mime_content_type($file['tmp_name']);
    if (!in_array($mime, $allowed)) fail('Invalid file type. Use JPEG, PNG, or WebP.');
    $ext = match($mime) {
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
    default => fail('Invalid file type')
};
    $name = uniqid('', true) . '.' . strtolower($ext);
    $dir  = UPLOAD_DIR . $subdir . '/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    move_uploaded_file($file['tmp_name'], $dir . $name);
    return $subdir . '/' . $name;
}

// ── Age Calculator ────────────────────────────────────────────
function calcAge(string $dob): int {
    return (int)date_diff(date_create($dob), date_create('today'))->y;
}

// ── Notification ─────────────────────────────────────────────
function notify(int $userId, string $type, string $title, string $body, array $data = []): void {
    $db = getDB();
    $db->prepare("INSERT INTO notifications (user_id,type,title,body,data) VALUES (?,?,?,?,?)")
       ->execute([$userId, $type, $title, $body, json_encode($data)]);
}

// ── Route dispatcher ─────────────────────────────────────────
function route(array $routes): void {
    $method = $_SERVER['REQUEST_METHOD'];
    $path   = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    // strip leading api/ segment if present
    $path   = preg_replace('#^api/#', '', $path);

    foreach ($routes as $pattern => $handler) {
        [$m, $p] = explode(' ', $pattern, 2);
        if ($m !== $method && $m !== '*') continue;
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $p) . '$#';
        if (preg_match($regex, $path, $matches)) {
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            $handler($params);
            return;
        }
    }
    fail('Route not found.', 404);
}
