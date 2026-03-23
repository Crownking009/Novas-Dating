<?php
/**
 * One-time migration for new preference and attribute fields.
 * Safe to run multiple times (idempotent).
 */
require_once __DIR__ . '/../config/database.php';

$db = Database::get();

$cols = $db->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_ASSOC);
$colNames = array_column($cols, 'name');

$adds = [
    'dealbreakers' => "ALTER TABLE users ADD COLUMN dealbreakers TEXT DEFAULT '[]'",
    'relationship_intent' => "ALTER TABLE users ADD COLUMN relationship_intent TEXT DEFAULT 'open'",
    'smoker' => "ALTER TABLE users ADD COLUMN smoker INTEGER DEFAULT 0",
    'heavy_drinker' => "ALTER TABLE users ADD COLUMN heavy_drinker INTEGER DEFAULT 0",
    'has_kids' => "ALTER TABLE users ADD COLUMN has_kids INTEGER DEFAULT 0",
    'pet_allergy' => "ALTER TABLE users ADD COLUMN pet_allergy INTEGER DEFAULT 0",
    'lives_far_away' => "ALTER TABLE users ADD COLUMN lives_far_away INTEGER DEFAULT 0",
    'workaholic' => "ALTER TABLE users ADD COLUMN workaholic INTEGER DEFAULT 0",
];

foreach ($adds as $col => $sql) {
    if (!in_array($col, $colNames, true)) {
        $db->exec($sql);
        echo "Added column: {$col}\n";
    }
}

// Normalize existing rows
$db->exec("UPDATE users SET relationship_intent = 'open' WHERE relationship_intent IS NULL OR relationship_intent = ''");
$db->exec("UPDATE users SET dealbreakers = '[]' WHERE dealbreakers IS NULL OR dealbreakers = ''");
$db->exec("UPDATE users SET smoker = 0 WHERE smoker IS NULL");
$db->exec("UPDATE users SET heavy_drinker = 0 WHERE heavy_drinker IS NULL");
$db->exec("UPDATE users SET has_kids = 0 WHERE has_kids IS NULL");
$db->exec("UPDATE users SET pet_allergy = 0 WHERE pet_allergy IS NULL");
$db->exec("UPDATE users SET lives_far_away = 0 WHERE lives_far_away IS NULL");
$db->exec("UPDATE users SET workaholic = 0 WHERE workaholic IS NULL");

echo "Normalization complete.\n";
