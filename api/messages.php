<?php
/**
 * Novas API — Messaging
 * GET  /api/messages.php?action=list&match_id=X   — get messages in a match
 * POST /api/messages.php?action=send               — send a message
 * POST /api/messages.php?action=read&match_id=X    — mark messages as read
 * POST /api/messages.php?action=gift               — send a virtual gift
 * GET  /api/messages.php?action=unread             — unread count across all
 * DELETE /api/messages.php?action=delete&id=X      — delete a message
 */
require_once __DIR__ . '/../includes/helpers.php';

$action = $_GET['action'] ?? '';
match($action) {
    'list'   => listMessages(),
    'send'   => sendMessage(),
    'read'   => markRead(),
    'gift'   => sendGift(),
    'unread' => unreadCount(),
    'delete' => deleteMessage(),
    default  => error('Unknown action', 404),
};

function emitRealtime(int $userId, string $event, array $data): void {
    $url = getenv('REALTIME_EMIT_URL') ?: 'http://localhost:8080/emit';
    if (!$url) return;
    $secret = getenv('REALTIME_EMIT_SECRET') ?: '';
    $payload = json_encode([
        'user_id' => $userId,
        'event'   => $event,
        'data'    => $data
    ], JSON_UNESCAPED_SLASHES);
    $headers = "Content-Type: application/json\r\n";
    if ($secret) {
        $headers .= "X-Emit-Secret: {$secret}\r\n";
    }
    $opts = [
        'http' => [
            'method'  => 'POST',
            'header'  => $headers,
            'content' => $payload,
            'timeout' => 2
        ]
    ];
    @file_get_contents($url, false, stream_context_create($opts));
}

// Verify the user is part of a match and return match row
function getMatch(int $matchId, int $userId): array {
    $db   = Database::get();
    $stmt = $db->prepare("SELECT * FROM matches WHERE id=? AND (user1_id=? OR user2_id=?)");
    $stmt->execute([$matchId, $userId, $userId]);
    $match = $stmt->fetch();
    if (!$match) error('Match not found or access denied', 404);
    return $match;
}

function listMessages(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') error('Method not allowed', 405);
    $me      = auth();
    $matchId = (int)($_GET['match_id'] ?? 0);
    $limit   = min((int)($_GET['limit'] ?? 50), 100);
    $before  = $_GET['before'] ?? null; // cursor-based pagination
    $db      = Database::get();

    getMatch($matchId, $me['id']); // access check

    if ($before) {
        $stmt = $db->prepare("SELECT * FROM messages WHERE match_id=? AND created_at < ? ORDER BY created_at DESC LIMIT ?");
        $stmt->execute([$matchId, $before, $limit]);
    } else {
        $stmt = $db->prepare("SELECT * FROM messages WHERE match_id=? ORDER BY created_at DESC LIMIT ?");
        $stmt->execute([$matchId, $limit]);
    }
    $messages = array_reverse($stmt->fetchAll());

    // Enrich with sender info
    $result = [];
    foreach ($messages as $msg) {
        $sender = $db->prepare("SELECT id,first_name,avatar FROM users WHERE id=?");
        $sender->execute([$msg['sender_id']]);
        $s = $sender->fetch();
        $result[] = [
            'id'         => $msg['id'],
            'match_id'   => $msg['match_id'],
            'sender_id'  => $msg['sender_id'],
            'sender_name'=> $s['first_name'] ?? 'Unknown',
            'sender_avatar' => null,
            'is_mine'    => $msg['sender_id'] === $me['id'],
            'content'    => $msg['content'],
            'type'       => $msg['type'],
            'gift_type'  => $msg['gift_type'],
            'is_read'    => (bool)$msg['is_read'],
            'created_at' => $msg['created_at'],
        ];
    }

    // Auto-mark incoming as read
    $db->prepare("UPDATE messages SET is_read=1 WHERE match_id=? AND sender_id!=? AND is_read=0")
       ->execute([$matchId, $me['id']]);

    respond(['messages' => $result, 'count' => count($result)]);
}

function sendMessage(): void {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);

    $me = auth();

// Block fake accounts from messaging
if (!empty($me['is_fake'])) {
    error('Account under review. Messaging disabled.', 403);
}
    rateLimit('msg_'.$me['id'], 10, 60);

    $matchId = (int)input('match_id', 0);
    $content = trim(sanitize(input('content', '')));
    $type    = input('type', 'text');
    $db      = Database::get();

    if (!$matchId) error('match_id required');
    if (!in_array($type, ['text','gift','image'])) error('Invalid message type');
    if ($type === 'text' && (!$content || strlen($content) > 2000)) error('Message content required (max 2000 chars)');

    $match = getMatch($matchId, $me['id']);

    $db->prepare("INSERT INTO messages(match_id,sender_id,content,type) VALUES(?,?,?,?)")
       ->execute([$matchId, $me['id'], $content, $type]);
    $msgId = (int)$db->lastInsertId();

    // Notify the other person
    $otherId = $match['user1_id'] === $me['id'] ? $match['user2_id'] : $match['user1_id'];
    notify($otherId, 'message', "New message from {$me['first_name']}!", mb_substr($content, 0, 60), ['match_id' => $matchId]);

    emitRealtime($otherId, 'message', [
        'id'         => $msgId,
        'match_id'   => $matchId,
        'sender_id'  => $me['id'],
        'sender_name'=> $me['first_name'],
        'type'       => $type,
        'content'    => $content,
        'gift_type'  => null,
        'is_read'    => false,
        'created_at' => date('Y-m-d H:i:s'),
    ]);

    respond([
        'id'         => $msgId,
        'match_id'   => $matchId,
        'sender_id'  => $me['id'],
        'is_mine'    => true,
        'content'    => $content,
        'type'       => $type,
        'is_read'    => false,
        'created_at' => date('Y-m-d H:i:s'),
    ], 201);
}

function markRead(): void {
    $me      = auth();
    $matchId = (int)($_GET['match_id'] ?? input('match_id', 0));
    getMatch($matchId, $me['id']);
    $db = Database::get();
    $db->prepare("UPDATE messages SET is_read=1 WHERE match_id=? AND sender_id!=?")->execute([$matchId, $me['id']]);
    success('Messages marked as read');
}

function sendGift(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') error('Method not allowed', 405);
    $me         = auth();
    $matchId    = (int)input('match_id', 0);
    $giftType   = sanitize(input('gift_type', ''));
    $db         = Database::get();

    $gifts = ['rose'=>0,'chocolate'=>0,'bouquet'=>0,'diamond'=>50,'butterfly'=>0,'star'=>20,'ring'=>100,'crown'=>150];
    if (!array_key_exists($giftType, $gifts)) error('Invalid gift type');

    $cost = $gifts[$giftType];
    if ($cost > 0 && $me['coins'] < $cost) error('Insufficient coins');

    $match = getMatch($matchId, $me['id']);

    // Deduct coins
    if ($cost > 0) {
        $db->prepare("UPDATE users SET coins=coins-? WHERE id=?")->execute([$cost, $me['id']]);
    }

    $db->prepare("INSERT INTO messages(match_id,sender_id,content,type,gift_type) VALUES(?,?,?,?,?)")
       ->execute([$matchId, $me['id'], "Sent a $giftType 🎁", 'gift', $giftType]);
    $msgId = (int)$db->lastInsertId();

    $otherId = $match['user1_id'] === $me['id'] ? $match['user2_id'] : $match['user1_id'];
    $db->prepare("INSERT INTO gifts(sender_id,receiver_id,gift_type,coins_cost) VALUES(?,?,?,?)")
       ->execute([$me['id'], $otherId, $giftType, $cost]);
    notify($otherId, 'gift', "You received a gift! 🎁", "{$me['first_name']} sent you a $giftType!", ['match_id'=>$matchId]);

    emitRealtime($otherId, 'gift', [
        'id'         => $msgId,
        'match_id'   => $matchId,
        'sender_id'  => $me['id'],
        'sender_name'=> $me['first_name'],
        'type'       => 'gift',
        'content'    => "Sent a $giftType",
        'gift_type'  => $giftType,
        'is_read'    => false,
        'created_at' => date('Y-m-d H:i:s'),
    ]);

    respond(['id'=>$msgId,'gift_type'=>$giftType,'message'=>"Gift sent! 🎁",'coins_remaining'=>$me['coins']-$cost], 201);
}

function unreadCount(): void {
    $me = auth();
    $db = Database::get();
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM messages m
        JOIN matches mt ON mt.id = m.match_id
        WHERE m.sender_id != ? AND m.is_read = 0
          AND (mt.user1_id = ? OR mt.user2_id = ?)
    ");
    $stmt->execute([$me['id'], $me['id'], $me['id']]);
    respond(['unread' => (int)$stmt->fetchColumn()]);
}

function deleteMessage(): void {
    $me    = auth();
    $msgId = (int)($_GET['id'] ?? input('id', 0));
    $db    = Database::get();
    $stmt  = $db->prepare("SELECT * FROM messages WHERE id=? AND sender_id=?");
    $stmt->execute([$msgId, $me['id']]);
    if (!$stmt->fetch()) error('Message not found', 404);
    $db->prepare("DELETE FROM messages WHERE id=?")->execute([$msgId]);
    success('Message deleted');
}
