<?php

require_once __DIR__ . '/../../config/config.php';

$admin = requireAdmin(); // only admins can access this

$db = getDB();

$users = $db->query("SELECT id, first_name, email, created_at, is_active FROM users ORDER BY created_at DESC")->fetchAll();

ok($users);