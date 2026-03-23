<?php
// ─── Logging Helper ─────────────────────────────────────────────────────────
function errorLog(string $msg): void {

    $dir = __DIR__ . '/../data';

    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $logFile = $dir . '/error.log';

    $entry = date('Y-m-d H:i:s') . " | " . $msg . "\n";

    file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
}

/**
 * Novas — Core Helpers
 * JWT auth, response helpers, middleware
 */

require_once __DIR__ . '/../config/database.php';

// ─── CORS & Headers ───────────────────────────────────────────────────────────
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: https://Novas.com');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ─── Response Helpers ─────────────────────────────────────────────────────────
function respond(mixed $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode(['success' => $code < 400, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function error(string $message, int $code = 400, array $extra = []): never {
    http_response_code($code);
    echo json_encode(array_merge(['success' => false, 'error' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

function success(string $message, array $data = []): never {
    respond(array_merge(['message' => $message], $data));
}

// ─── Input Helpers ────────────────────────────────────────────────────────────
function input(string $key, mixed $default = null): mixed {
    static $body = null;
    if ($body === null) {
        $raw = file_get_contents('php://input');
        $body = json_decode($raw, true) ?? [];
        // Also merge POST
        $body = array_merge($_POST, $body);
    }
    return $body[$key] ?? $default;
}

function inputAll(): array {
    $raw = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? [];
    return array_merge($_POST, $body);
}

function sanitize(string $val): string {
    return htmlspecialchars(strip_tags(trim($val)), ENT_QUOTES, 'UTF-8');
}

function required(array $fields): void {
    $data = inputAll();
    foreach ($fields as $field) {
        if (empty($data[$field]) && !isset($data[$field])) {
            error("Field '{$field}' is required", 422);
        }
    }
}

// ─── JWT ──────────────────────────────────────────────────────────────────────
function jwt_encode(array $payload): string {
    $header  = base64url_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $payload['iat'] = time();
    $payload['exp'] = time() + JWT_EXPIRY;
    $payload = base64url_encode(json_encode($payload));
    $sig     = base64url_encode(hash_hmac('sha256', "$header.$payload", JWT_SECRET, true));
    return "$header.$payload.$sig";
}

function jwt_decode(string $token): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$header, $payload, $sig] = $parts;
    $expected = base64url_encode(hash_hmac('sha256', "$header.$payload", JWT_SECRET, true));
    if (!hash_equals($expected, $sig)) return null;
    $data = json_decode(base64url_decode($payload), true);
    if (!$data || $data['exp'] < time()) return null;
    return $data;
}

function base64url_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}
function base64url_decode(string $data): string {
    return base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4));
}

// ─── Auth Middleware ───────────────────────────────────────────────────────────
function auth(): array {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
    if (preg_match('/Bearer\s+(.+)/i', $header, $m)) {
        $token = $m[1];
    } else {
        error('Unauthorized — no token provided', 401);
    }

    $payload = jwt_decode($token);
    if (!$payload) error('Unauthorized — invalid or expired token', 401);

    $db   = Database::get();
    $user = $db->prepare("SELECT * FROM users WHERE id = ? AND is_active = 1");
    $user->execute([$payload['id']]);
    $user = $user->fetch();

    if (!$user) error('User not found or deactivated', 401);

    // Update last_seen
    $db->prepare("UPDATE users SET last_seen = datetime('now') WHERE id = ?")->execute([$user['id']]);


    if($user['is_banned']){
    error('Account banned', 403);
    }
    return $user;
}

function authOptional(): ?array {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/Bearer\s+(.+)/i', $header, $m)) return null;
    $payload = jwt_decode($m[1]);
    if (!$payload) return null;
    $db = Database::get();
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND is_active = 1");
    $stmt->execute([$payload['id']]);
    return $stmt->fetch() ?: null;
}

function adminAuth(): array {
    $user = auth();
    if (!$user['is_admin']) error('Admin access required', 403);
    return $user;
}

// ─── User Formatting ──────────────────────────────────────────────────────────
function formatUser(array $u, bool $private = false): array {
    $base = [
        'id'           => $u['id'],
        'uuid'         => $u['uuid'],
        'first_name'   => $u['first_name'],
        'last_name'    => $private ? $u['last_name'] : substr($u['last_name'], 0, 1) . '.',
        'age'          => $u['dob'] ? (int)((time() - strtotime($u['dob'])) / 31557600) : null,
        'gender'       => $u['gender'],
        'city'         => $u['city'],
        'country'      => $u['country'],
        'bio'          => $u['bio'],
        'height'       => $u['height'],
        'education'    => $u['education'],
        'religion'     => $u['religion'],
        'looking_for'  => json_decode($u['looking_for'] ?? '[]', true),
        'interests'    => json_decode($u['interests'] ?? '[]', true),
        'avatar'       => $u['avatar'] ? '/uploads/avatars/' . $u['avatar'] : null,
        'is_verified'  => (bool)$u['is_verified'],
        'is_premium'   => (bool)$u['is_premium'],
        'is_online'    => (strtotime($u['last_seen']) > time() - 300),
        'last_seen'    => $u['last_seen'],
        'created_at'   => $u['created_at'],
    ];
    if ($private) {
        $base['email']       = $u['email'];
        $base['phone']       = $u['phone'];
        $base['dob']         = $u['dob'];
        $base['coins']       = $u['coins'];
        $base['orientation'] = $u['orientation'];
        $base['rel_status']  = $u['rel_status'];
        $base['age_min']     = $u['age_min'];
        $base['age_max']     = $u['age_max'];
        $base['max_distance']= $u['max_distance'];
        $base['interested_in']= $u['interested_in'];
        $base['relationship_intent']= $u['relationship_intent'];
        $base['dealbreakers'] = json_decode($u['dealbreakers'] ?? '[]', true);
        $base['smoker'] = (int)($u['smoker'] ?? 0);
        $base['heavy_drinker'] = (int)($u['heavy_drinker'] ?? 0);
        $base['has_kids'] = (int)($u['has_kids'] ?? 0);
        $base['pet_allergy'] = (int)($u['pet_allergy'] ?? 0);
        $base['lives_far_away'] = (int)($u['lives_far_away'] ?? 0);
        $base['workaholic'] = (int)($u['workaholic'] ?? 0);
        $base['is_admin']    = (bool)$u['is_admin'];
    }
    return $base;
}

// ─── Notification Helper ──────────────────────────────────────────────────────
function notify(int $userId, string $type, string $title, string $body = '', array $data = []): void {
    try {
        $db = Database::get();
        $db->prepare("INSERT INTO notifications (user_id,type,title,body,data) VALUES (?,?,?,?,?)")
           ->execute([$userId, $type, $title, $body, json_encode($data)]);
    } catch (Exception $e) { /* silent */ }
}

// ─── Pagination Helper ────────────────────────────────────────────────────────
function paginate(int $total, int $page, int $perPage): array {
    return [
        'total'        => $total,
        'per_page'     => $perPage,
        'current_page' => $page,
        'last_page'    => max(1, (int)ceil($total / $perPage)),
        'from'         => ($page - 1) * $perPage + 1,
        'to'           => min($page * $perPage, $total),
    ];
}

// ─── UUID ─────────────────────────────────────────────────────────────────────
function uuid(): string {
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff),
        mt_rand(0,0x0fff)|0x4000, mt_rand(0,0x3fff)|0x8000,
        mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff)
    );
}

// ─── Validate email ───────────────────────────────────────────────────────────
function validEmail(string $e): bool {
    return (bool)filter_var($e, FILTER_VALIDATE_EMAIL);
}

// ─── Age from DOB ─────────────────────────────────────────────────────────────
function ageFromDob(?string $dob): ?int {
    if (!$dob) return null;
    return (int)((time() - strtotime($dob)) / 31557600);
}

// ─── Match score (simple algorithm) ──────────────────────────────────────────
function matchScore(array $a, array $b): int {
    $score = 50; // base
    $ai = json_decode($a['interests'] ?? '[]', true);
    $bi = json_decode($b['interests'] ?? '[]', true);
    if ($ai && $bi) {
        $common = count(array_intersect($ai, $bi));
        $score += min(30, $common * 5);
    }
    // looking_for overlap
    $al = json_decode($a['looking_for'] ?? '[]', true);
    $bl = json_decode($b['looking_for'] ?? '[]', true);
    if (array_intersect($al, $bl)) $score += 10;
    // education match
    if ($a['education'] && $a['education'] === $b['education']) $score += 5;
    // religion match
    if ($a['religion'] && $a['religion'] === $b['religion']) $score += 5;
    return min(99, $score);
}


function validateImageUpload($file)
{
    if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
        error('No file uploaded');
    }

    $allowedMime = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    $allowedExt = [
        'jpg',
        'jpeg',
        'png',
        'webp'
    ];

    $mime = mime_content_type($file['tmp_name']);

    if (!in_array($mime, $allowedMime)) {
        error('Invalid file type');
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, $allowedExt)) {
        error('Invalid file extension');
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        error('Image too large (max 5MB)');
    }
}

require_once __DIR__ . '/rate_limit.php';
