<?php
/**
 * Novas API — Matching & Swipe
 * GET  /api/match.php?action=discover       — get profiles to swipe
 * POST /api/match.php?action=swipe           — swipe on a profile
 * GET  /api/match.php?action=matches         — get my matches list
 * GET  /api/match.php?action=likes           — who liked me
 * GET  /api/match.php?action=score&id=X      — compatibility score
 * DELETE /api/match.php?action=unmatch&match_id=X
 */
require_once __DIR__ . '/../includes/helpers.php';

$action = $_GET['action'] ?? '';
match($action) {
    'discover' => discover(),
    'swipe'    => swipe(),
    'matches'  => getMatches(),
    'likes'    => getLikes(),
    'score'    => getScore(),
    'unmatch'  => unmatch(),
    default    => error('Unknown action', 404),
};

function discover(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') error('Method not allowed', 405);
    $me     = auth();
    $myDealbreakers = json_decode($me['dealbreakers'] ?? '[]', true);
    $db     = Database::get();
    $limit  = min((int)($_GET['limit'] ?? 20), 50);
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $offset = ($page - 1) * $limit;

    // Build gender filter
    $genderFilter = '';
    $interested = $me['interested_in'] ?? 'everyone';
    if ($interested === 'men') $genderFilter = "AND u.gender = 'male'";
    elseif ($interested === 'women') $genderFilter = "AND u.gender = 'female'";
    elseif ($interested === 'non_binary') $genderFilter = "AND u.gender = 'non_binary'";
    $intentFilter = '';
    $relIntent = $me['relationship_intent'] ?? 'open';
    if ($relIntent && $relIntent !== 'open') {
        $intentFilter = "AND (u.relationship_intent = :relIntent OR u.relationship_intent = 'open' OR u.relationship_intent IS NULL)";
    }

    // Age filter
    $ageMin = (int)($me['age_min'] ?? 18);
    $ageMax = (int)($me['age_max'] ?? 80);

    // Exclude: self, already swiped, blocked
    $stmt = $db->prepare("
        SELECT u.* FROM users u
        WHERE u.id != :me
          AND u.is_active = 1
          $genderFilter
          $intentFilter
          AND u.id NOT IN (
              SELECT swiped_id FROM swipes WHERE swiper_id = :me2
          )
          AND u.id NOT IN (
              SELECT blocked_id FROM blocks WHERE blocker_id = :me3
              UNION
              SELECT blocker_id FROM blocks WHERE blocked_id = :me4
          )
          AND (
              u.dob IS NULL OR
              CAST(strftime('%Y', 'now') - strftime('%Y', u.dob) AS INTEGER) BETWEEN :ageMin AND :ageMax
          )
ORDER BY
            CASE WHEN u.boost_until > datetime('now') THEN 0 ELSE 1 END,
            CASE WHEN EXISTS(SELECT 1 FROM swipes s WHERE s.swiper_id = :me_super AND s.swiped_id = u.id AND s.direction = 'superlike') THEN 0 ELSE 1 END,
            u.is_verified DESC,
            u.last_seen DESC
        LIMIT :limit OFFSET :offset
    ");

    $stmt->bindValue(':me', $me['id'], PDO::PARAM_INT);
    $stmt->bindValue(':me2', $me['id'], PDO::PARAM_INT);
    $stmt->bindValue(':me3', $me['id'], PDO::PARAM_INT);
$stmt->bindValue(':me4', $me['id'], PDO::PARAM_INT);
    $stmt->bindValue(':me_super', $me['id'], PDO::PARAM_INT);
    $stmt->bindValue(':ageMin', $ageMin, PDO::PARAM_INT);
    $stmt->bindValue(':ageMax', $ageMax, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    if ($intentFilter) {
        $stmt->bindValue(':relIntent', $relIntent, PDO::PARAM_STR);
    }
    $stmt->execute();
    $users = $stmt->fetchAll();

    // Attach photos + score for each
    $results = [];
    foreach ($users as $u) {
        if (violatesDealbreakers($myDealbreakers, $u)) {
            continue;
        }
        $photos = $db->prepare("SELECT * FROM photos WHERE user_id=? ORDER BY is_main DESC LIMIT 6");
        $photos->execute([$u['id']]);
        $formatted = formatUser($u, false);
        $formatted['photos'] = array_map(fn($p)=>['id'=>$p['id'],'url'=>'/uploads/photos/'.$p['filename'],'is_main'=>(bool)$p['is_main']], $photos->fetchAll());
        $formatted['match_score'] = matchScore($me, $u);
        $results[] = $formatted;
    }

    respond(['profiles' => $results, 'count' => count($results), 'page' => $page]);
}

function violatesDealbreakers(array $dealbreakers, array $p): bool {
    if (!$dealbreakers) return false;
    $map = [
        'smokers' => 'smoker',
        'heavy drinkers' => 'heavy_drinker',
        'has kids' => 'has_kids',
        'pet allergies' => 'pet_allergy',
        'lives far away' => 'lives_far_away',
        'workaholics' => 'workaholic'
    ];
    foreach ($dealbreakers as $d) {
        $key = strtolower(trim((string)$d));
        if (isset($map[$key]) && !empty($p[$map[$key]])) {
            return true;
        }
    }
    return false;
}

function swipe(): void {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);

    $me = auth();
    rateLimit('swipe_'.$me['id'], 100, 86400);

    $db        = Database::get();
    $swipedId  = (int)input('user_id', 0);
    $direction = input('direction', '');

        if (!$swipedId) {
            errorLog('Swipe failed: missing user_id');
            error('user_id required');
        }
        if (!in_array($direction, ['like','pass','superlike'])) {
            errorLog('Swipe failed: invalid direction ' . $direction);
            error('direction must be like, pass, or superlike');
        }
        if ($swipedId === $me['id']) {
            errorLog('Swipe failed: attempted self-swipe');
            error('Cannot swipe on yourself');
        }

    // Check target exists

    $target->execute([$swipedId]);
    $target = $target->fetch();
    if (!$target) error('User not found', 404);

    // Upsert swipe

    $existing = $db->prepare("SELECT 1 FROM swipes WHERE swiper_id=? AND swiped_id=?");
$existing->execute([$me['id'], $swipedId]);

if ($existing->fetch()) {
    error('You already swiped this profile');
}

    $db->prepare("INSERT INTO swipes(swiper_id,swiped_id,direction,created_at) VALUES(?,?,?,datetime('now'))")
       ->execute([$me['id'], $swipedId, $direction]);

    $matched = false;
    $matchId = null;

    if (in_array($direction, ['like','superlike'])) {
        // Check if they already liked us
        $theirSwipe = $db->prepare("SELECT direction FROM swipes WHERE swiper_id=? AND swiped_id=?");
        $theirSwipe->execute([$swipedId, $me['id']]);
        $their = $theirSwipe->fetchColumn();

        if ($their && in_array($their, ['like','superlike'])) {
            // It's a match! Create match record
            $u1 = min($me['id'], $swipedId);
            $u2 = max($me['id'], $swipedId);

            $existing = $db->prepare("SELECT id FROM matches WHERE user1_id=? AND user2_id=?");
            $existing->execute([$u1, $u2]);

            if (!$existing->fetch()) {
                $db->prepare("INSERT INTO matches(user1_id,user2_id) VALUES(?,?)")->execute([$u1, $u2]);
                $matchId = (int)$db->lastInsertId();
                $matched = true;

                // Notify both
                notify($swipedId, 'match', "It's a Match! 💕", "You and {$me['first_name']} liked each other!", ['user_id' => $me['id']]);
                notify($me['id'],  'match', "It's a Match! 💕", "You and {$target['first_name']} liked each other!", ['user_id' => $swipedId]);
            }
        } else {
            // Notify target that someone liked them (without revealing who — free teaser)
if ($direction === 'superlike') {
                notify($swipedId, 'superlike', "{$me['first_name']} Super Liked you! ⭐", "You're a top pick – higher match priority!", ['user_id' => $me['id'], 'type' => 'superlike']);
            } else {
                notify($swipedId, 'like', 'Someone likes you! 💕', 'A new person liked your profile. See who it is!');
            }
        }
    }

    // Update quota if superlike used
    if ($direction === 'superlike' && !(int)$me['is_premium']) {
        $db->prepare("UPDATE users SET super_likes_today = super_likes_today + 1 WHERE id = ?")->execute([$me['id']]);
    }

    respond(['matched' => $matched, 'match_id' => $matchId, 'direction' => $direction]);
}

function getMatches(): void {

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') error('Method not allowed', 405);

    $me     = auth();
    $db     = Database::get();
    $limit  = min((int)($_GET['limit'] ?? 30), 50);
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $offset = ($page - 1) * $limit;

    $stmt = $db->prepare("
        SELECT 
            m.id as match_id,
            m.created_at as matched_at,
            u.*
        FROM matches m
        JOIN users u 
            ON u.id = CASE 
                WHEN m.user1_id = :me THEN m.user2_id
                ELSE m.user1_id
            END
        WHERE (m.user1_id = :me2 OR m.user2_id = :me3)
        AND u.is_active = 1
        ORDER BY m.created_at DESC
        LIMIT :limit OFFSET :offset
    ");

    $stmt->bindValue(':me', $me['id'], PDO::PARAM_INT);
    $stmt->bindValue(':me2', $me['id'], PDO::PARAM_INT);
    $stmt->bindValue(':me3', $me['id'], PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();

    $matches = array_map(function($u) {
        return array_merge(formatUser($u, false), [
            'match_id'   => $u['match_id'],
            'matched_at' => $u['matched_at'],
        ]);
    }, $rows);

    respond([
        'matches' => $matches,
        'page' => $page,
        'count' => count($matches)
    ]);
}

function getLikes(): void {
    $me = auth();
    $db = Database::get();

    // Who liked me (and I haven't swiped back yet)
    $stmt = $db->prepare("
        SELECT u.*, s.direction, s.created_at as liked_at
        FROM swipes s
        JOIN users u ON u.id = s.swiper_id
        WHERE s.swiped_id = :me
          AND s.direction IN ('like','superlike')
          AND u.is_active = 1
          AND s.swiper_id NOT IN (SELECT swiped_id FROM swipes WHERE swiper_id = :me2)
        ORDER BY s.direction DESC, s.created_at DESC
        LIMIT 50
    ");
    $stmt->bindValue(':me',  $me['id'], PDO::PARAM_INT);
    $stmt->bindValue(':me2', $me['id'], PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $likes = array_map(fn($r) => array_merge(formatUser($r, false), ['direction' => $r['direction'], 'liked_at' => $r['liked_at']]), $rows);
    respond(['likes' => $likes, 'count' => count($likes)]);
}

function getScore(): void {
    $me       = auth();
    $targetId = (int)($_GET['id'] ?? 0);
    if (!$targetId) error('id required');
    $db   = Database::get();
    $stmt = $db->prepare("SELECT * FROM users WHERE id=? AND is_active=1");
    $stmt->execute([$targetId]);
    $target = $stmt->fetch();
    if (!$target) error('User not found', 404);
    respond(['score' => matchScore($me, $target), 'user_id' => $targetId]);
}

function unmatch(): void {
    $me      = auth();
    $matchId = (int)($_GET['match_id'] ?? input('match_id', 0));
    $db      = Database::get();

    $stmt = $db->prepare("SELECT * FROM matches WHERE id=? AND (user1_id=? OR user2_id=?)");
    $stmt->execute([$matchId, $me['id'], $me['id']]);
    if (!$stmt->fetch()) error('Match not found', 404);

    $db->prepare("DELETE FROM matches WHERE id=?")->execute([$matchId]);
    success('Unmatched successfully');
}
