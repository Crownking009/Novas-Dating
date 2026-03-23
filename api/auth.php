<?php
/**
 * Novas Dating API — Authentication
 * POST /api/auth.php?action=register
 * POST /api/auth.php?action=login
 * POST /api/auth.php?action=logout
 * GET  /api/auth.php?action=me
 * POST /api/auth.php?action=forgot-password
 * POST /api/auth.php?action=reset-password
 */

require_once __DIR__ . '/../includes/helpers.php';

$action = $_GET['action'] ?? '';

match ($action) {
    'register'        => registerUser(),
    'login'           => loginUser(),
    'logout'          => logoutUser(),
    'me'              => getMe(),
    'refresh'         => refreshToken(),
    'forgot-password' => forgotPassword(),
    'reset-password'  => resetPassword(),
    default           => error('Unknown action', 404),
};


/**
 * Register new user
 */
function registerUser(): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
rateLimit('register_' . $ip, 3, 60);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        error('Method not allowed', 405);
    }

    $firstName = trim(input('first_name',''));
    $lastName  = trim(input('last_name',''));
    $email     = strtolower(trim(input('email','')));
    $password  = input('password','');
    $dob       = input('dob','');
    $phone     = input('phone','');
    $country   = input('country','');
    $city      = input('city','');

    if (!$firstName || !$lastName || !$email || !$password) {
        error('Missing required fields');
    }

    if (!validEmail($email)) {
        error('Invalid email address');
    }

    if (strlen($password) < 8) {
        error('Password must be at least 8 characters');
    }
    if (strlen($password) > 255) {
    error('Password too long');
}

    $db = Database::get();

   $check = $db->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(?)");
    $check->execute([$email]);

    if ($check->fetch()) {
        error('An account with this email already exists', 409);
    }

    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $uid  = uuid();

    // Fake user detection
    $fake = 0;

    $disposableDomains = [
        'mailinator.com',
        'tempmail.com',
        '10minutemail.com',
        'guerrillamail.com',
        'yopmail.com'
    ];

    $emailParts  = explode('@', $email);
    $emailDomain = $emailParts[1] ?? '';

    if (in_array($emailDomain, $disposableDomains)) {
        $fake = 1;
    }

    if (!$phone || !$dob || !$country || !$city) {
        $fake = 1;
    }

    try {

        $db->beginTransaction();

        $db->prepare("
            INSERT INTO users
            (uuid, first_name, last_name, email, password, dob, phone, country, city, is_fake)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $uid,
            $firstName,
            $lastName,
            $email,
            $hash,
            $dob ?: null,
            $phone ?: null,
            $country ?: null,
            $city ?: null,
            $fake
        ]);

        $userId = (int)$db->lastInsertId();

        // Lower safety score for suspicious accounts
if ($fake) {
    $db->prepare("
        UPDATE users
        SET safety_score = 60
        WHERE id = ?
    ")->execute([$userId]);
}

        $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        $db->commit();

    } catch (Exception $e) {

        $db->rollBack();
        error('Registration failed', 500);

    }

    $token = jwt_encode([
        'id'    => $userId,
        'uuid'  => $uid,
        'email' => $email
    ]);

    notify(
        $userId,
        'welcome',
'Welcome to Novas Dating! 🌸',
        'Complete your profile to get better matches!'
    );

    respond([
        'token'   => $token,
        'user'    => formatUser($user, true),
'message' => 'Welcome to Novas Dating! 🌸'
    ], 201);
}



/**
 * Login
 */
function loginUser(): void {

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
rateLimit('login_' . $ip, 5, 60);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        error('Method not allowed', 405);
    }

    $email    = strtolower(trim(input('email', '')));
    $password = input('password', '');

    if (!$email || !$password) {
        error('Email and password are required');
    }

    $db = Database::get();

    $stmt = $db->prepare("
        SELECT * FROM users
        WHERE email = ?
        AND is_active = 1
    ");

    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        error('Invalid email or password', 401);
    }

    // Block banned users
if (!empty($user['is_banned'])) {
    error('Your account has been suspended', 403);
}

// Block highly suspicious accounts
if (isset($user['safety_score']) && $user['safety_score'] < 30) {
    error('Account suspended for suspicious activity', 403);
}
    if ($user['is_fake']) {
    error('Account flagged for review', 403);
}

    $db->prepare("
        UPDATE users
        SET last_seen = datetime('now')
        WHERE id = ?
    ")->execute([$user['id']]);

    $token = jwt_encode([
        'id'    => $user['id'],
        'uuid'  => $user['uuid'],
        'email' => $user['email']
    ]);

    respond([
        'token'   => $token,
        'user'    => formatUser($user, true),
        'message' => 'Welcome back! 💕'
    ]);
}



/**
 * Logout
 */
function logoutUser(): void {

    $user = authOptional();

    if ($user) {
        Database::get()->prepare("
            UPDATE users
            SET last_seen = datetime('now')
            WHERE id = ?
        ")->execute([$user['id']]);
    }

    success('Logged out successfully');
}



/**
 * Current user
 */
function getMe(): void {

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        error('Method not allowed', 405);
    }

    $user = auth();

    $db = Database::get();

    $photos = $db->prepare("
        SELECT *
        FROM photos
        WHERE user_id = ?
        ORDER BY is_main DESC, order_num ASC
    ");

    $photos->execute([$user['id']]);

    $data = formatUser($user, true);

    $data['photos'] = array_map(
        fn($p) => [
            'id'      => $p['id'],
            'url'     => '/uploads/photos/' . $p['filename'],
            'is_main' => (bool)$p['is_main']
        ],
        $photos->fetchAll()
    );

    respond($data);
}



/**
 * Refresh token
 */
function refreshToken(): void {

    $user = auth();

    $token = jwt_encode([
        'id'    => $user['id'],
        'uuid'  => $user['uuid'],
        'email' => $user['email']
    ]);

    respond([
        'token' => $token
    ]);
}



/**
 * Forgot password
 */
function forgotPassword(): void {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        error('Method not allowed', 405);
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    rateLimit('forgot_' . $ip, 3, 60);

    $email = strtolower(trim(input('email','')));

    if (!$email || !validEmail($email)) {
        error('Valid email required');
    }

    $db = Database::get();

    $stmt = $db->prepare("
        SELECT id
        FROM users
        WHERE email = ?
        AND is_active = 1
    ");

    $stmt->execute([$email]);

    if ($stmt->fetch()) {
        rateLimit('forgot_email_' . $email, 3, 3600);

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $exp = date('Y-m-d H:i:s', strtotime('+1 hour'));

        $db->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$email]);
        $db->prepare("
            INSERT INTO password_resets (email, token, expires_at)
            VALUES (?, ?, ?)
        ")->execute([$email, $tokenHash, $exp]);

        $baseUrl = getenv('SITE_URL') ?: 'https://yourdomain.com';
        $resetLink = rtrim($baseUrl, '/') . '/reset-password?token=' . urlencode($token);
$subject = 'Reset your Novas Dating password';
        $body = "We received a request to reset your Novas password.\n\n" .
                "Reset link (valid for 1 hour):\n" . $resetLink . "\n\n" .
                "If you did not request this, you can ignore this email.";
        $from = getenv('MAIL_FROM') ?: 'no-reply@yourdomain.com';
        $headers = "From: " . $from . "\r\n" .
                   "Reply-To: " . $from . "\r\n" .
                   "Content-Type: text/plain; charset=UTF-8\r\n";
        $sent = @mail($email, $subject, $body, $headers);
        if (!$sent) {
            errorLog('Password reset mail failed for ' . $email);
        }
    }

    success('If that email exists, a reset link has been sent.');
}



/**
 * Reset password
 */
function resetPassword(): void {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        error('Method not allowed', 405);
    }

    $token    = input('token','');
    $password = input('password','');

    if (!$token || !$password) {
        error('Token and password required');
    }

    if (strlen($password) < 8) {
        error('Password must be at least 8 characters');
    }

    $db = Database::get();

    $stmt = $db->prepare("
        SELECT *
        FROM password_resets
        WHERE token = ?
        AND used = 0
        AND expires_at > datetime('now')
    ");

    $stmt->execute([hash('sha256', $token)]);
    $reset = $stmt->fetch();

    if (!$reset) {
        error('Invalid or expired token', 400);
    }

    $db->prepare("
        UPDATE users
        SET password = ?,
            updated_at = datetime('now'),
            safety_score = CASE WHEN safety_score - 10 < 0 THEN 0 ELSE safety_score - 10 END,
            is_fake = 1,
            is_banned = CASE WHEN safety_score - 10 < 30 THEN 1 ELSE is_banned END
        WHERE email = ?
    ")->execute([
        password_hash($password, PASSWORD_BCRYPT, ['cost'=>12]),
        $reset['email']
    ]);

    $db->prepare("
        UPDATE password_resets
        SET used = 1
        WHERE id = ?
    ")->execute([$reset['id']]);

    success('Password reset successfully. Please log in.');
}
