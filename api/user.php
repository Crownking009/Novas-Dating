<?php
/**
 * Novas API — Notifications, Blocks, Reports
 * GET  /api/user.php?action=notifications
 * POST /api/user.php?action=read-notification&id=X
 * POST /api/user.php?action=read-all-notifications
 * POST /api/user.php?action=block&user_id=X
 * DELETE /api/user.php?action=unblock&user_id=X
 * POST /api/user.php?action=report
 * DELETE /api/user.php?action=delete-account
 * GET  /api/user.php?action=search
 */
require_once __DIR__ . '/../includes/helpers.php';

$action = $_GET['action'] ?? '';
match($action) {
    'notifications'          => getNotifications(),
    'read-notification'      => readNotification(),
    'read-all-notifications' => readAllNotifications(),
    'block'                  => blockUser(),
    'unblock'                => unblockUser(),
    'report'                 => reportUser(),
    'delete-account'         => deleteAccount(),
    'search'                 => searchUsers(),
    default                  => error('Unknown action', 404),
};

function getNotifications(): void {
    $me    = auth();
    $db    = Database::get();
    $limit = min((int)($_GET['limit'] ?? 30), 50);
    $stmt  = $db->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT ?");
    $stmt->execute([$me['id'], $limit]);
    $notifs = $stmt->fetchAll();

    $unread = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
    $unread->execute([$me['id']]);

    respond(['notifications' => array_map(fn($n)=>array_merge($n,['data'=>json_decode($n['data'],true)]), $notifs), 'unread_count' => (int)$unread->fetchColumn()]);
}

function readNotification(): void {
    $me = auth();
    $id = (int)($_GET['id'] ?? input('id', 0));
    $db = Database::get();
    $db->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")->execute([$id, $me['id']]);
    success('Notification marked as read');
}

function readAllNotifications(): void {
    $me = auth();
    $db = Database::get();
    $db->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$me['id']]);
    success('All notifications marked as read');
}

function blockUser(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);
    $me       = auth();
    $targetId = (int)input('user_id', 0);
    if (!$targetId || $targetId === $me['id']) {
        errorLog('Block failed: invalid user_id ' . $targetId);
        error('Invalid user');
    }
    $db = Database::get();
    $db->prepare("INSERT OR IGNORE INTO blocks(blocker_id,blocked_id) VALUES(?,?)")->execute([$me['id'], $targetId]);
    success('User blocked');
}

function unblockUser(): void {
    $me       = auth();
    $targetId = (int)($_GET['user_id'] ?? input('user_id', 0));
    $db       = Database::get();
    $db->prepare("DELETE FROM blocks WHERE blocker_id=? AND blocked_id=?")->execute([$me['id'], $targetId]);
    success('User unblocked');
}

function reportUser(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);
    $me         = auth();
    $reportedId = (int)input('user_id', 0);
    $reason     = sanitize(input('reason', ''));
    $details    = sanitize(input('details', ''));

    if (!$reportedId) {
        errorLog('Report failed: missing user_id');
        error('user_id required');
    }
    if (!$reason) {
        errorLog('Report failed: missing reason');
        error('Reason required');
    }

    $allowed = ['fake_profile','inappropriate_content','harassment','spam','underage','other'];
    if (!in_array($reason, $allowed)) error('Invalid reason');

    $db = Database::get();
    $db->prepare("INSERT INTO reports(reporter_id,reported_id,reason,details) VALUES(?,?,?,?)")
       ->execute([$me['id'], $reportedId, $reason, $details]);

    success('Report submitted. Our team will review this shortly.');
}

function deleteAccount(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'DELETE') error('Method not allowed', 405);
    $me       = auth();
    $password = input('password', '');
    $db       = Database::get();

    if ($password) {
        if (!password_verify($password, $me['password'])) {
            errorLog('Delete account failed: incorrect password for user ' . $me['id']);
            error('Incorrect password', 401);
        }
    }

    // Delete photos
    $photos = $db->prepare("SELECT filename FROM photos WHERE user_id=?");
    $photos->execute([$me['id']]);
    foreach ($photos->fetchAll() as $p) {
        $path = UPLOAD_PATH . 'photos/' . $p['filename'];
        if (file_exists($path)) unlink($path);
    }

    $db->prepare("DELETE FROM users WHERE id=?")->execute([$me['id']]);
    success('Account deleted. We\'re sad to see you go 💔');
}

function searchUsers(): void {
    $me    = auth();
    $q     = sanitize($_GET['q'] ?? '');
    $limit = min((int)($_GET['limit'] ?? 20), 50);
    if (strlen($q) < 2) error('Search query too short');

    $db   = Database::get();
    $stmt = $db->prepare("
        SELECT * FROM users
        WHERE is_active=1 AND is_admin=0 AND id != ?
          AND (first_name LIKE ? OR city LIKE ? OR country LIKE ?)
        LIMIT ?
    ");
    $like = "%$q%";
    $stmt->execute([$me['id'], $like, $like, $like, $limit]);

    respond(['users' => array_map(fn($u)=>formatUser($u,false), $stmt->fetchAll())]);
}
