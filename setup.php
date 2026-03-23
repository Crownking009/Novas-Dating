<?php
/**
 * Novas Dating — First-Run Setup Script
 * Visit: https://yourdomain.com/setup.php ONCE after uploading files
 * Then DELETE this file immediately!
 */

// ---- Change these before running! ----
$adminEmail    = 'crownking009@gmail.com';
$adminPassword = 'Jesusislord666';
$adminFirst    = 'Admin';
$adminLast     = 'Novas Dating';
// ---------------------------------------

// Security: only run once
$lockFile = __DIR__ . '/data/.setup_done';
if (file_exists($lockFile)) {
    die('<h2>Setup already completed. Please delete setup.php from your server!</h2>');
}

require_once __DIR__ . '/config/database.php';

try {
    $db = Database::get();

    // Create data directory
    if (!is_dir(__DIR__ . '/data')) mkdir(__DIR__ . '/data', 0755, true);

    // Create upload directories
    foreach (['uploads/avatars', 'uploads/photos', 'uploads/videos'] as $dir) {
        if (!is_dir(__DIR__ . '/' . $dir)) mkdir(__DIR__ . '/' . $dir, 0755, true);
        // Create .htaccess to protect PHP execution in uploads
        $htaccess = __DIR__ . '/' . $dir . '/.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "php_flag engine off\nOptions -ExecCGI\n<FilesMatch \"\\.php$\">\nDeny from all\n</FilesMatch>");
        }
    }

    // Check if admin already exists
    $exists = $db->prepare("SELECT id FROM users WHERE email = ?");
    $exists->execute([$adminEmail]);

    if ($exists->fetch()) {
        echo '<p style="color:orange">Admin account already exists.</p>';
    } else {
        // Create admin account
        $uid  = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff),
            mt_rand(0,0x0fff)|0x4000, mt_rand(0,0x3fff)|0x8000,
            mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff)
        );
        $hash = password_hash($adminPassword, PASSWORD_BCRYPT, ['cost' => 12]);

        $db->prepare("INSERT INTO users
            (uuid,first_name,last_name,email,password,is_admin,is_verified,is_premium)
            VALUES (?,?,?,?,?,1,1,1)")
           ->execute([$uid, $adminFirst, $adminLast, $adminEmail, $hash]);

        echo '<p style="color:green">✅ Admin account created: <strong>' . htmlspecialchars($adminEmail) . '</strong></p>';
    }

    // Lock file
    file_put_contents($lockFile, date('Y-m-d H:i:s'));

    echo '<p style="color:green">✅ Database initialized successfully</p>';
    echo '<p style="color:green">✅ Upload directories created</p>';
    echo '<p style="color:red"><strong>⚠️ DELETE this setup.php file from your server NOW!</strong></p>';
    echo '<p><a href="/admin/">Go to Admin Dashboard →</a></p>';

} catch (Exception $e) {
    echo '<p style="color:red">Setup error: ' . htmlspecialchars($e->getMessage()) . '</p>';
}
?>
<title>Novas Dating Setup</title>
<style>body{font-family:sans-serif;max-width:600px;margin:80px auto;padding:2rem;background:#0F0807;color:#F8EDEC}
h1{color:#C4635A;margin-bottom:2rem}a{color:#C9924A}</style></head>
<h1>🌸 Novas Dating Setup</h1>
