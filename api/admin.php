<?php
/**
 * Novas API - Admin Dashboard
 * All routes require is_admin = 1
 * GET  /api/admin.php?action=stats
 * GET  /api/admin.php?action=users
 * GET  /api/admin.php?action=user&id=X
 * POST /api/admin.php?action=ban&id=X
 * POST /api/admin.php?action=unban&id=X
 * POST /api/admin.php?action=verify&id=X
 * POST /api/admin.php?action=make-admin&id=X
 * GET  /api/admin.php?action=reports
 * POST /api/admin.php?action=resolve-report&id=X
 * GET  /api/admin.php?action=messages
 * DELETE /api/admin.php?action=delete-user&id=X
 */
require_once __DIR__ . '/../includes/helpers.php';

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
rateLimit('admin_'.$ip, 60, 60);

$action = $_GET['action'] ?? '';
match($action) {
    'stats'          => stats(),
    'users'          => listUsers(),
    'user'           => getUser(),
    'ban'            => banUser(),
    'unban'          => unbanUser(),
    'verify'         => verifyUser(),
    'make-admin'     => makeAdmin(),
    'reports'        => listReports(),
    'resolve-report' => resolveReport(),
    'messages'       => listMessages(),
    'delete-user'    => deleteUser(),
    default          => error('Unknown admin action', 404),
};

function stats(): void {
    $admin = adminAuth();
    $db    = Database::get();

    $q = fn($sql) => $db->query($sql)->fetchColumn();

    respond([
        'users' => [
            'total'    => (int)$q("SELECT COUNT(*) FROM users WHERE is_admin=0"),
            'active'   => (int)$q("SELECT COUNT(*) FROM users WHERE is_active=1 AND is_admin=0"),
            'verified' => (int)$q("SELECT COUNT(*) FROM users WHERE is_verified=1"),
            'new_today'=> (int)$q("SELECT COUNT(*) FROM users WHERE date(created_at)=date('now')"),
            'online'   => (int)$q("SELECT COUNT(*) FROM users WHERE last_seen > datetime('now','-5 minutes') AND is_admin=0"),
            'premium'  => (int)$q("SELECT COUNT(*) FROM users WHERE is_premium=1"),
        ],
        'matches' => [
            'total'    => (int)$q("SELECT COUNT(*) FROM matches"),
            'today'    => (int)$q("SELECT COUNT(*) FROM matches WHERE date(created_at)=date('now')"),
            'this_week'=> (int)$q("SELECT COUNT(*) FROM matches WHERE created_at > datetime('now','-7 days')"),
        ],
        'messages' => [
            'total'    => (int)$q("SELECT COUNT(*) FROM messages"),
            'today'    => (int)$q("SELECT COUNT(*) FROM messages WHERE date(created_at)=date('now')"),
        ],
        'swipes' => [
            'total'    => (int)$q("SELECT COUNT(*) FROM swipes"),
            'likes'    => (int)$q("SELECT COUNT(*) FROM swipes WHERE direction='like'"),
            'today'    => (int)$q("SELECT COUNT(*) FROM swipes WHERE date(created_at)=date('now')"),
        ],
        'reports' => [
            'pending'  => (int)$q("SELECT COUNT(*) FROM reports WHERE status='pending'"),
            'total'    => (int)$q("SELECT COUNT(*) FROM reports"),
        ],
        'db_size' => file_exists(DB_PATH)
    ? round(filesize(DB_PATH) / 1024 / 1024, 2) . ' MB'
    : 'N/A',
    ]);
}

function listUsers(): void {
    $admin   = adminAuth();
    $db      = Database::get();
    $limit   = min((int)($_GET['limit'] ?? 25), 100);
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $offset  = ($page - 1) * $limit;
    $search = trim($_GET['search'] ?? '');
    $filter  = $_GET['filter'] ?? 'all';

    $where = ["is_admin = 0"];
    $params = [];

    if ($search) {
        $where[]  = "(first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)";
        $like     = "%$search%";
        $params   = array_merge($params, [$like, $like, $like]);
    }

    if ($filter === 'banned')   $where[] = "is_active = 0";
    if ($filter === 'verified') $where[] = "is_verified = 1";
    if ($filter === 'online')   $where[] = "last_seen > datetime('now','-5 minutes')";
    if ($filter === 'reported') {
        $where[] = "id IN (SELECT reported_id FROM reports WHERE status='pending')";
    }

    $whereStr = 'WHERE ' . implode(' AND ', $where);

    $total = $db->prepare("SELECT COUNT(*) FROM users $whereStr");
    $total->execute($params);

    $stmt = $db->prepare("SELECT * FROM users $whereStr ORDER BY created_at DESC LIMIT $limit OFFSET $offset");
$stmt->execute($params);
    $users = $stmt->fetchAll();

    respond([
        'users'      => array_map(fn($u) => formatUser($u, true), $users),
        'pagination' => paginate((int)$total->fetchColumn(), $page, $limit),
    ]);
}

function getUser(): void {
    $admin = adminAuth();
    $id    = (int)($_GET['id'] ?? 0);
    if (!$id) error('User ID required');
    $db    = Database::get();

    $stmt = $db->prepare("SELECT * FROM users WHERE id=?");
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    if (!$user) error('User not found', 404);

    $data = formatUser($user, true);

    // Stats
    $stmt = $db->prepare("SELECT COUNT(*) FROM photos WHERE user_id=?");
$stmt->execute([$id]);
$photosCount = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM reports WHERE reported_id=?");
$stmt->execute([$id]);
$reportsCount = (int)$stmt->fetchColumn();

$data['stats'] = [
    'photos'  => $photosCount,
    'reports' => $reportsCount
];

    $photos = $db->prepare("SELECT * FROM photos WHERE user_id=? ORDER BY is_main DESC");
    $photos->execute([$id]);
    $data['photos'] = array_map(fn($p)=>['id'=>$p['id'],'url'=>'/uploads/photos/'.$p['filename'],'is_main'=>(bool)$p['is_main']], $photos->fetchAll());

    respond($data);
}

function banUser(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);
    $admin = adminAuth();
    $id    = (int)($_GET['id'] ?? input('id', 0));
    if (!$id || $id === $admin['id']) error('Invalid user ID');
    $db = Database::get();
    $db->prepare("UPDATE users SET is_active=0, updated_at=datetime('now') WHERE id=? AND is_admin=0")->execute([$id]);
    success("User #$id has been banned");
}

function unbanUser(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);
    $admin = adminAuth();
    $id    = (int)($_GET['id'] ?? input('id', 0));
    if (!$id) error('Invalid user ID');
    $db = Database::get();
    $db->prepare("UPDATE users SET is_active=1, updated_at=datetime('now') WHERE id=?")->execute([$id]);
    success("User #$id has been unbanned");
}

function verifyUser(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);
    $admin = adminAuth();
    $id    = (int)($_GET['id'] ?? input('id', 0));
    if (!$id) error('Invalid user ID');
    $db = Database::get();
    $db->prepare("UPDATE users SET is_verified=1, updated_at=datetime('now') WHERE id=?")->execute([$id]);
    notify($id, 'verified', 'Profile Verified', 'Your profile has been verified. You now have a badge.');
    success("User #$id has been verified");
}

function makeAdmin(): void {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);

    $admin = adminAuth();

    $superAdmins = array_filter(array_map('intval', explode(',', getenv('SUPER_ADMIN_IDS') ?: '')));
    if ($superAdmins) {
        if (!in_array((int)$admin['id'], $superAdmins, true)) {
            error('Only super admin can create admins', 403);
        }
    } else {
        if (empty($admin['is_super_admin']) || (int)$admin['is_super_admin'] !== 1) {
            error('Only super admin can create admins. Set SUPER_ADMIN_IDS env.', 403);
        }
    }

    $id = (int)($_GET['id'] ?? input('id', 0));

    if (!$id) error('Invalid user ID');

    $db = Database::get();

    $db->prepare("UPDATE users SET is_admin=1 WHERE id=?")->execute([$id]);

    success("User #$id is now an admin");
}

function listReports(): void {
    $admin  = adminAuth();
    $db     = Database::get();
    $status = $_GET['status'] ?? 'pending';
    $limit  = min((int)($_GET['limit'] ?? 20), 100);
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $offset = ($page - 1) * $limit;

    $stmt = $db->prepare("
        SELECT r.*,
               rep.first_name as reporter_name, rep.email as reporter_email,
               repd.first_name as reported_name, repd.email as reported_email
        FROM reports r
        JOIN users rep  ON rep.id  = r.reporter_id
        JOIN users repd ON repd.id = r.reported_id
        WHERE r.status = ?
        ORDER BY r.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$status, $limit, $offset]);

    $total = $db->prepare("SELECT COUNT(*) FROM reports WHERE status=?");
    $total->execute([$status]);

    respond(['reports' => $stmt->fetchAll(), 'pagination' => paginate((int)$total->fetchColumn(), $page, $limit)]);
}

function resolveReport(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);
    $admin  = adminAuth();
    $id     = (int)($_GET['id'] ?? input('id', 0));
    $status = input('status', 'resolved');
    if (!in_array($status, ['resolved','dismissed'])) error('Invalid status');
    $db = Database::get();
    $db->prepare("UPDATE reports SET status=? WHERE id=?")->execute([$status, $id]);
    success("Report #$id marked as $status");
}

function listMessages(): void {
    $admin   = adminAuth();
    $db      = Database::get();
    $matchId = (int)($_GET['match_id'] ?? 0);
    $limit   = min((int)($_GET['limit'] ?? 50), 200);

    if ($matchId) {
        $stmt = $db->prepare("SELECT m.*,u.first_name,u.email FROM messages m JOIN users u ON u.id=m.sender_id WHERE m.match_id=? ORDER BY m.created_at DESC LIMIT ?");
        $stmt->execute([$matchId, $limit]);
    } else {
        $stmt = $db->prepare("SELECT m.*,u.first_name,u.email FROM messages m JOIN users u ON u.id=m.sender_id ORDER BY m.created_at DESC LIMIT ?");
        $stmt->execute([$limit]);
    }
    respond(['messages' => $stmt->fetchAll()]);
}

function deleteUser(): void {

    if ($_SERVER['REQUEST_METHOD'] !== 'DELETE' && $_SERVER['REQUEST_METHOD'] !== 'POST')
        error('Method not allowed', 405);

    $admin = adminAuth();

    $id = (int)($_GET['id'] ?? input('id', 0));

    if (!$id || $id === $admin['id']) {
        error('Cannot delete this user');
    }

    $db = Database::get();

    // Delete photos from disk
    $photos = $db->prepare("SELECT filename FROM photos WHERE user_id=?");
    $photos->execute([$id]);
    foreach ($photos->fetchAll() as $p) {
        $path = rtrim(UPLOAD_PATH, '/\\') . '/photos/' . $p['filename'];
        if (file_exists($path)) unlink($path);
    }

    $db->prepare("DELETE FROM users WHERE id=? AND is_admin=0")->execute([$id]);
    success("User #$id permanently deleted");
}
