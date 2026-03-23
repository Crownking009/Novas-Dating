<?php
require_once __DIR__.'/../database.php';
require_once __DIR__.'/../auth.php';
require_once __DIR__.'/../utils.php';

header('Content-Type: application/json');

$user = auth();
$db = Database::get();

/*
--------------------------------
Load current user preferences
--------------------------------
*/

$stmt = $db->prepare("
SELECT
id,
age_min,
age_max,
relationship_intent,
interested_in,
dealbreakers,
max_distance,
latitude,
longitude
FROM users
WHERE id = ?
");

$stmt->execute([$user['id']]);
$me = $stmt->fetch();

$ageMin = $me['age_min'] ?? 18;
$ageMax = $me['age_max'] ?? 50;
$maxDistance = $me['max_distance'] ?? 100;
$myLat = $me['latitude'];
$myLng = $me['longitude'];
$myDealbreakers = json_decode($me['dealbreakers'] ?? '[]', true);
$interested = $me['interested_in'] ?? 'everyone';
$relIntent = $me['relationship_intent'] ?? 'open';

$genderFilter = '';
if ($interested === 'men') $genderFilter = "AND u.gender = 'male'";
elseif ($interested === 'women') $genderFilter = "AND u.gender = 'female'";
elseif ($interested === 'non_binary') $genderFilter = "AND u.gender = 'non_binary'";

$intentFilter = '';
if ($relIntent && $relIntent !== 'open') {
  $intentFilter = "AND (u.relationship_intent = :relIntent OR u.relationship_intent = 'open' OR u.relationship_intent IS NULL)";
}

/*
--------------------------------
Main Discover Query
--------------------------------
*/

$query = "
SELECT
u.id,
u.first_name,
u.last_name,
u.city,
u.country,
u.bio,
u.avatar,
u.is_verified,
u.is_premium,
u.boost_until,
u.last_seen,
u.latitude,
u.longitude,
u.smoker,
u.heavy_drinker,
u.has_kids,
u.pet_allergy,
u.lives_far_away,
u.workaholic,

CAST((strftime('%Y','now') - strftime('%Y',u.dob)) AS INTEGER) AS age

FROM users u

WHERE
u.id != :me
AND u.is_active = 1
AND u.is_banned = 0

-- age filter
AND age BETWEEN :ageMin AND :ageMax
$genderFilter
$intentFilter

-- exclude already swiped
AND u.id NOT IN (
SELECT swiped_id FROM swipes WHERE swiper_id = :me
)

-- exclude blocked
AND u.id NOT IN (
SELECT blocked_id FROM blocks WHERE blocker_id = :me
)

AND u.id NOT IN (
SELECT blocker_id FROM blocks WHERE blocked_id = :me
)

LIMIT 100
";

$stmt = $db->prepare($query);
$params = [
  ':me'=>$user['id'],
  ':ageMin'=>$ageMin,
  ':ageMax'=>$ageMax
];
if ($intentFilter) {
  $params[':relIntent'] = $relIntent;
}
$stmt->execute($params);

$profiles = $stmt->fetchAll();

/*
--------------------------------
Distance Calculation
--------------------------------
*/

function distanceKm($lat1,$lon1,$lat2,$lon2){

if(!$lat1 || !$lat2) return null;

$earth = 6371;

$dLat = deg2rad($lat2-$lat1);
$dLon = deg2rad($lon2-$lon1);

$a =
sin($dLat/2) * sin($dLat/2) +
cos(deg2rad($lat1)) *
cos(deg2rad($lat2)) *
sin($dLon/2) *
sin($dLon/2);

$c = 2 * atan2(sqrt($a),sqrt(1-$a));

return $earth * $c;

}

function violatesDealbreakers(array $dealbreakers, array $p): bool {
if(!$dealbreakers) return false;
$map = [
    'smokers' => 'smoker',
    'heavy drinkers' => 'heavy_drinker',
    'has kids' => 'has_kids',
    'pet allergies' => 'pet_allergy',
    'lives far away' => 'lives_far_away',
    'workaholics' => 'workaholic'
];
foreach($dealbreakers as $d){
    $key = strtolower(trim((string)$d));
    if(isset($map[$key]) && !empty($p[$map[$key]])){
        return true;
    }
}
return false;
}

/*
--------------------------------
Filter by distance
--------------------------------
*/

$result=[];

foreach($profiles as $p){

$dist = distanceKm($myLat,$myLng,$p['latitude'],$p['longitude']);

if($dist===null || $dist <= $maxDistance){

if (violatesDealbreakers($myDealbreakers, $p)) {
    continue;
}

$p['distance_km'] = round($dist ?? 0);

$p['name']=$p['first_name'].' '.$p['last_name'];

if(!$p['avatar']){
$p['avatar']='/uploads/default-avatar.png';
}

unset($p['smoker'],$p['heavy_drinker'],$p['has_kids'],$p['pet_allergy'],$p['lives_far_away'],$p['workaholic']);

$result[]=$p;

}

}

/*
--------------------------------
Smart Ranking
--------------------------------
Boosted users first
Premium next
Active users next
--------------------------------
*/

usort($result,function($a,$b){

$boostA = strtotime($a['boost_until'] ?? '0');
$boostB = strtotime($b['boost_until'] ?? '0');

if($boostA > time() && $boostB <= time()) return -1;
if($boostB > time() && $boostA <= time()) return 1;

if($a['is_premium'] && !$b['is_premium']) return -1;
if($b['is_premium'] && !$a['is_premium']) return 1;

$lastA = strtotime($a['last_seen']);
$lastB = strtotime($b['last_seen']);

return $lastB <=> $lastA;

});

/*
--------------------------------
Limit results
--------------------------------
*/

$result = array_slice($result,0,25);

/*
--------------------------------
Return response
--------------------------------
*/

echo json_encode([
'status'=>'success',
'count'=>count($result),
'data'=>$result
]);
