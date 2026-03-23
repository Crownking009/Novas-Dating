<?php

require_once __DIR__.'/../../includes/helpers.php';
require_once __DIR__.'/../../config/database.php';

$admin = requireAdmin();

$db = Database::get();

$users = $db->query("
SELECT 
id,
first_name,
email,
safety_score,
is_fake,
created_at

FROM users

WHERE is_fake = 1
OR safety_score <= 50

ORDER BY safety_score ASC
LIMIT 100
")->fetchAll();

ok($users);