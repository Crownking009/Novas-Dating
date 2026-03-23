<?php
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

$me = auth();

/*
|--------------------------------------------------------------------------
| Rate limit reports
| 3 reports per minute per user
|--------------------------------------------------------------------------
*/
rateLimit('report_'.$me['id'], 3, 60);

/*
|--------------------------------------------------------------------------
| Get inputs
|--------------------------------------------------------------------------
*/
$reported_id = (int) input('reported_id', 0);
$reason      = trim(input('reason', ''));
$details     = trim(input('details', ''));

if (!$reported_id) {
    fail('User to report is required.');
}

if (!$reason) {
    fail('Reason is required.');
}

if ($reported_id == $me['id']) {
    fail('You cannot report yourself.');
}

/*
|--------------------------------------------------------------------------
| Prevent duplicate reports
|--------------------------------------------------------------------------
*/
$db = Database::get();

$exists = $db->prepare("
    SELECT id 
    FROM reports 
    WHERE reporter_id = ? AND reported_id = ?
");

$exists->execute([$me['id'], $reported_id]);

if ($exists->fetch()) {
    fail('You already reported this user.');
}

/*
|--------------------------------------------------------------------------
| Insert report
|--------------------------------------------------------------------------
*/
$stmt = $db->prepare("
    INSERT INTO reports (reporter_id, reported_id, reason, details)
    VALUES (?, ?, ?, ?)
");

$stmt->execute([
    $me['id'],
    $reported_id,
    $reason,
    $details
]);

/*
|--------------------------------------------------------------------------
| Reduce safety score of reported user
|--------------------------------------------------------------------------
*/
$db->prepare("
    UPDATE users
    SET safety_score = safety_score - 5
    WHERE id = ?
")->execute([$reported_id]);

/*
|--------------------------------------------------------------------------
| Auto-flag user if safety score too low
|--------------------------------------------------------------------------
*/
$db->prepare("
    UPDATE users
    SET is_fake = 1
    WHERE id = ? AND safety_score <= 50
")->execute([$reported_id]);

ok([
    'message' => 'Report submitted successfully.'
]);