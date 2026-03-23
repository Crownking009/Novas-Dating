<?php

require_once __DIR__.'/../../includes/helpers.php';
require_once __DIR__.'/../../config/database.php';

$admin = requireAdmin();

$user_id = (int) input('user_id',0);
$ban     = (int) input('ban',1);

if(!$user_id){
    fail('User id required');
}

$db = Database::get();

$db->prepare("
UPDATE users
SET is_banned = ?
WHERE id = ?
")->execute([$ban,$user_id]);

ok([
'message' => $ban ? 'User banned' : 'User unbanned'
]);