<?php

require_once __DIR__.'/../../includes/helpers.php';
require_once __DIR__.'/../../config/database.php';

$admin = requireAdmin();

$user_id = (int) input('user_id',0);

if(!$user_id){
    fail('User id required');
}

$db = Database::get();

$db->prepare("
DELETE FROM users
WHERE id = ?
")->execute([$user_id]);

ok([
'message'=>'User deleted'
]);