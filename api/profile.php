<?php
/**
 * Novas API — Profile Management
 * GET    /api/profile.php?action=get&id=X     — view profile
 * PUT    /api/profile.php?action=update        — update own profile
 * POST   /api/profile.php?action=upload-photo  — upload photo
 * DELETE /api/profile.php?action=delete-photo&photo_id=X
 * POST   /api/profile.php?action=set-main-photo&photo_id=X
 * POST   /api/profile.php?action=boost         — activate profile boost
 * GET    /api/profile.php?action=photos&id=X
 */
require_once __DIR__ . '/../includes/helpers.php';

$action = $_GET['action'] ?? '';
match($action) {
    'get'             => getProfile(),
    'update'          => updateProfile(),
    'upload-photo'    => uploadPhoto(),
    'delete-photo'    => deletePhoto(),
    'set-main-photo'  => setMainPhoto(),
    'boost'           => boostProfile(),
    'photos'          => getPhotos(),
    default           => error('Unknown action', 404),
};

function getProfile(): void {
    $me  = authOptional();
    $id  = (int)($_GET['id'] ?? 0);
    $db  = Database::get();

    if ($id) {
        $stmt = $db->prepare("SELECT * FROM users WHERE id=? AND is_active=1");
        $stmt->execute([$id]);
    } elseif ($me) {
        $stmt = $db->prepare("SELECT * FROM users WHERE id=?");
        $stmt->execute([$me['id']]);
    } else {
        error('User ID required or must be authenticated', 400);
    }

    $user = $stmt->fetch();
    if (!$user) error('User not found', 404);

    $isOwn = $me && $me['id'] === $user['id'];

    // Check block
    if ($me && !$isOwn) {
        $blocked = $db->prepare("SELECT id FROM blocks WHERE (blocker_id=? AND blocked_id=?) OR (blocker_id=? AND blocked_id=?)");
        $blocked->execute([$me['id'],$user['id'],$user['id'],$me['id']]);
        if ($blocked->fetch()) error('Profile not available', 403);
    }

    $photos = $db->prepare("SELECT * FROM photos WHERE user_id=? ORDER BY is_main DESC, order_num ASC");
    $photos->execute([$user['id']]);

    $data = formatUser($user, $isOwn);
    $data['photos'] = array_map(fn($p) => [
        'id'      => $p['id'],
        'url'     => '/uploads/photos/' . $p['filename'],
        'is_main' => (bool)$p['is_main'],
    ], $photos->fetchAll());

    // Match score if viewing someone else
    if ($me && !$isOwn) {
        $meData = $db->prepare("SELECT * FROM users WHERE id=?");
        $meData->execute([$me['id']]);
        $data['match_score'] = matchScore($meData->fetch(), $user);

        // Check if already liked
        $liked = $db->prepare("SELECT direction FROM swipes WHERE swiper_id=? AND swiped_id=?");
        $liked->execute([$me['id'], $user['id']]);
        $data['my_swipe'] = $liked->fetchColumn() ?: null;
    }

    respond($data);
}

function updateProfile(): void {
    if (!in_array($_SERVER['REQUEST_METHOD'], ['POST','PUT'])) error('Method not allowed', 405);
    $user = auth();
    $db   = Database::get();

    $allowed = ['first_name','last_name','bio','city','country','height','education',
                'religion','rel_status','gender','orientation','looking_for','interested_in',
                'interests','dealbreakers','relationship_intent','age_min','age_max',
                'max_distance','phone','dob','latitude','longitude',
                'smoker','heavy_drinker','has_kids','pet_allergy','lives_far_away','workaholic'];

    $updates = [];
    $params  = [];

    foreach ($allowed as $field) {
        $val = input($field);
        if ($val === null) continue;

        if ($field === 'dob' && $val) {
            $age = ageFromDob($val);
            if ($age < 18) error('Must be at least 18 years old');
        }

        if (in_array($field, ['looking_for','interests','dealbreakers'])) {
            $val = json_encode(is_array($val) ? $val : json_decode($val, true) ?? []);
        }

        if ($field === 'relationship_intent' && $val) {
            $allowedIntents = ['open','serious','slow','unsure'];
            if (!in_array($val, $allowedIntents, true)) {
                error('Invalid relationship intent');
            }
        }
        if ($field === 'interested_in' && $val) {
            $allowedInterested = ['everyone','men','women','non_binary'];
            if (!in_array($val, $allowedInterested, true)) {
                error('Invalid interested_in value');
            }
        }
        if (in_array($field, ['smoker','heavy_drinker','has_kids','pet_allergy','lives_far_away','workaholic'])) {
            $val = (int)(!!$val);
        }

        if (in_array($field, ['first_name','last_name','bio','city','country'])) {
            $val = sanitize((string)$val);
        }

        $updates[] = "$field = ?";
        $params[]  = $val;
    }

    if (empty($updates)) error('No fields to update');

    $params[] = $user['id'];
    $db->prepare("UPDATE users SET " . implode(', ', $updates) . ", updated_at=datetime('now') WHERE id=?")
       ->execute($params);

    $stmt = $db->prepare("SELECT * FROM users WHERE id=?");
    $stmt->execute([$user['id']]);
    respond(formatUser($stmt->fetch(), true));
}

function uploadPhoto(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);
    $user = auth();
    $db   = Database::get();

    if (!isset($_FILES['photo'])) error('No photo file uploaded');
    $file = $_FILES['photo'];
    if ($file['error'] !== UPLOAD_ERR_OK) error('Upload error: ' . $file['error']);
    if ($file['size'] > MAX_PHOTO_SIZE) error('File too large. Maximum 5MB allowed.');

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, ALLOWED_PHOTO_TYPES)) error('Invalid file type. JPEG, PNG or WebP only.');

    // Check count
    $count = $db->prepare("SELECT COUNT(*) FROM photos WHERE user_id=?");
    $count->execute([$user['id']]);
    if ((int)$count->fetchColumn() >= 9) error('Maximum 9 photos allowed');

    $ext      = pathinfo($file['name'], PATHINFO_EXTENSION) ?: 'jpg';
    $filename = $user['uuid'] . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . strtolower($ext);
    $dest     = UPLOAD_PATH . 'photos/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) error('Failed to save photo');

    // Check if first photo — make it main
    $isFirst = (int)$count->fetchColumn() === 0;
    $order   = (int)($db->prepare("SELECT COUNT(*) FROM photos WHERE user_id=?")->execute([$user['id']]) ? $count->fetchColumn() : 0);

    $db->prepare("INSERT INTO photos (user_id,filename,is_main,order_num) VALUES (?,?,?,?)")
       ->execute([$user['id'], $filename, $isFirst ? 1 : 0, $order]);

    // Set as avatar if first
    if ($isFirst) {
        $db->prepare("UPDATE users SET avatar=? WHERE id=?")->execute([$filename, $user['id']]);
    }

    respond([
        'id'      => (int)$db->lastInsertId(),
        'url'     => '/uploads/photos/' . $filename,
        'is_main' => $isFirst,
        'message' => 'Photo uploaded successfully',
    ], 201);
}

function deletePhoto(): void {
    $user     = auth();
    $photoId  = (int)($_GET['photo_id'] ?? input('photo_id', 0));
    $db       = Database::get();

    $stmt = $db->prepare("SELECT * FROM photos WHERE id=? AND user_id=?");
    $stmt->execute([$photoId, $user['id']]);
    $photo = $stmt->fetch();
    if (!$photo) error('Photo not found', 404);

    // Delete file
    $path = UPLOAD_PATH . 'photos/' . $photo['filename'];
    if (file_exists($path)) unlink($path);

    $db->prepare("DELETE FROM photos WHERE id=?")->execute([$photoId]);

    // If was main, promote next
    if ($photo['is_main']) {
        $next = $db->prepare("SELECT id,filename FROM photos WHERE user_id=? ORDER BY order_num ASC LIMIT 1");
        $next->execute([$user['id']]);
        $nextPhoto = $next->fetch();
        if ($nextPhoto) {
            $db->prepare("UPDATE photos SET is_main=1 WHERE id=?")->execute([$nextPhoto['id']]);
            $db->prepare("UPDATE users SET avatar=? WHERE id=?")->execute([$nextPhoto['filename'], $user['id']]);
        } else {
            $db->prepare("UPDATE users SET avatar=NULL WHERE id=?")->execute([$user['id']]);
        }
    }

    success('Photo deleted successfully');
}

function setMainPhoto(): void {
    $user    = auth();
    $photoId = (int)($_GET['photo_id'] ?? input('photo_id', 0));
    $db      = Database::get();

    $stmt = $db->prepare("SELECT * FROM photos WHERE id=? AND user_id=?");
    $stmt->execute([$photoId, $user['id']]);
    if (!$stmt->fetch()) error('Photo not found', 404);

    $db->prepare("UPDATE photos SET is_main=0 WHERE user_id=?")->execute([$user['id']]);
    $db->prepare("UPDATE photos SET is_main=1 WHERE id=?")->execute([$photoId]);

    $filename = $db->prepare("SELECT filename FROM photos WHERE id=?");
    $filename->execute([$photoId]);
    $db->prepare("UPDATE users SET avatar=? WHERE id=?")->execute([$filename->fetchColumn(), $user['id']]);

    success('Main photo updated');
}

function boostProfile(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);
    $user = auth();
    $db   = Database::get();

    // During launch, boost is free
    $exp = date('Y-m-d H:i:s', strtotime('+30 minutes'));
    $db->prepare("UPDATE users SET boost_until=? WHERE id=?")->execute([$exp, $user['id']]);
    $db->prepare("INSERT INTO boosts(user_id,expires_at) VALUES(?,?)")->execute([$user['id'], $exp]);

    respond(['boost_until' => $exp, 'message' => '⚡ Your profile is boosted for 30 minutes!']);
}

function getPhotos(): void {
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) error('User ID required');
    $db = Database::get();
    $stmt = $db->prepare("SELECT * FROM photos WHERE user_id=? ORDER BY is_main DESC, order_num ASC");
    $stmt->execute([$id]);
    respond(array_map(fn($p) => ['id'=>$p['id'],'url'=>'/uploads/photos/'.$p['filename'],'is_main'=>(bool)$p['is_main']], $stmt->fetchAll()));
}
