<?php
/**
 * Novas Dating — SQLite Database Initializer
 * Run once automatically on first request
 */

define('DB_PATH', __DIR__ . '/Novas Dating.db');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA journal_mode=WAL');
        $pdo->exec('PRAGMA foreign_keys=ON');
        initSchema($pdo);
    }
    return $pdo;
}

function initSchema(PDO $pdo): void {
    $pdo->exec("
   CREATE TABLE IF NOT EXISTS users (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    first_name  TEXT NOT NULL,
    last_name   TEXT NOT NULL,
    email       TEXT UNIQUE NOT NULL,
    password    TEXT NOT NULL,
    phone       TEXT,
    dob         TEXT,
    country     TEXT,
    city        TEXT,
    gender      TEXT,
    orientation TEXT DEFAULT 'Everyone',
    height      TEXT,
    religion    TEXT,
    education   TEXT,
    rel_status  TEXT DEFAULT 'Single',
    bio         TEXT,
    interests   TEXT DEFAULT '[]',
    looking_for TEXT DEFAULT '["Love & Romance"]',
    dealbreakers TEXT DEFAULT '[]',
    relationship_intent TEXT DEFAULT 'open',
    interested_in TEXT DEFAULT 'everyone',
    smoker INTEGER DEFAULT 0,
    heavy_drinker INTEGER DEFAULT 0,
    has_kids INTEGER DEFAULT 0,
    pet_allergy INTEGER DEFAULT 0,
    lives_far_away INTEGER DEFAULT 0,
    workaholic INTEGER DEFAULT 0,
    age_min     INTEGER DEFAULT 18,
    age_max     INTEGER DEFAULT 50,
    max_distance INTEGER DEFAULT 50,
    avatar      TEXT DEFAULT 'default.png',
    is_verified INTEGER DEFAULT 0,
    is_online   INTEGER DEFAULT 0,
    is_premium  INTEGER DEFAULT 1,
    boost_until TEXT,
    coins       INTEGER DEFAULT 500,
    is_admin    INTEGER DEFAULT 0,
    is_banned   INTEGER DEFAULT 0,
    signup_ip   TEXT,
    last_seen   TEXT,
    created_at  TEXT DEFAULT (datetime('now')),
    updated_at  TEXT DEFAULT (datetime('now')),
    is_fake     INTEGER DEFAULT 0,
    safety_score INTEGER DEFAULT 100,
    UNIQUE(email),
    CHECK(gender IN ('male','female','non_binary','prefer_not_to_say')),
    CHECK(rel_status IN ('single','in_a_relationship','married','complicated','prefer_not_to_say')),
    CHECK(orientation IN ('straight','gay','bisexual','pansexual','asexual','prefer_not_to_say')),
    CHECK(is_verified IN (0,1)),
    CHECK(is_online IN (0,1)),
    CHECK(is_premium IN (0,1)),
    CHECK(is_admin IN (0,1)),
    CHECK(is_banned IN (0,1)),
    CHECK(is_fake IN (0,1)),
    CHECK(safety_score >= 0 AND safety_score <= 100),  
    CHECK(age_min >= 18 AND age_min <= 100),
    CHECK(age_max >= age_min AND age_max <= 100),
    CHECK(max_distance >= 1 AND max_distance <= 500),
    CHECK(json_valid(interests)),
    CHECK(json_valid(looking_for)),
    CHECK(json_valid(dealbreakers)),
    CHECK(relationship_intent IN ('open','serious','slow','unsure')),
    CHECK(interested_in IN ('everyone','men','women','non_binary')),  
    CHECK(smoker IN (0,1)),
    CHECK(heavy_drinker IN (0,1)),
    CHECK(has_kids IN (0,1)),
    CHECK(pet_allergy IN (0,1)),
    CHECK(lives_far_away IN (0,1)),
    CHECK(workaholic IN (0,1)),
    CHECK(created_at <= datetime('now')),
    CHECK(updated_at <= datetime('now')),
    CHECK(boost_until IS NULL OR boost_until > datetime('now')),
    CHECK((is_premium = 1 AND boost_until IS NOT NULL) OR (is_premium = 0 AND boost_until IS NULL)),
    CHECK((is_banned = 1 AND is_online = 0) OR (is_banned = 0))
    );

    CREATE TABLE IF NOT EXISTS swipes (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        swiper_id  INTEGER NOT NULL,
        swiped_id  INTEGER NOT NULL,
        action     TEXT NOT NULL CHECK(action IN ('like','superlike','pass')),
        created_at TEXT DEFAULT (datetime('now')),
        UNIQUE(swiper_id, swiped_id),
        FOREIGN KEY(swiper_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY(swiped_id) REFERENCES users(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS matches (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        user1_id   INTEGER NOT NULL,
        user2_id   INTEGER NOT NULL,
        created_at TEXT DEFAULT (datetime('now')),
        UNIQUE(user1_id, user2_id),
        FOREIGN KEY(user1_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY(user2_id) REFERENCES users(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS conversations (
        id           INTEGER PRIMARY KEY AUTOINCREMENT,
        match_id     INTEGER NOT NULL,
        user1_id     INTEGER NOT NULL,
        user2_id     INTEGER NOT NULL,
        last_message TEXT,
        last_msg_at  TEXT,
        created_at   TEXT DEFAULT (datetime('now')),
        FOREIGN KEY(match_id) REFERENCES matches(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS messages (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        conversation_id INTEGER NOT NULL,
        sender_id       INTEGER NOT NULL,
        type            TEXT DEFAULT 'text' CHECK(type IN ('text','image','gift','audio')),
        content         TEXT NOT NULL,
        is_read         INTEGER DEFAULT 0,
        created_at      TEXT DEFAULT (datetime('now')),
        FOREIGN KEY(conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
        FOREIGN KEY(sender_id) REFERENCES users(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS gifts (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        sender_id   INTEGER NOT NULL,
        receiver_id INTEGER NOT NULL,
        gift_type   TEXT NOT NULL,
        gift_emoji  TEXT NOT NULL,
        coins_cost  INTEGER DEFAULT 0,
        created_at  TEXT DEFAULT (datetime('now')),
        FOREIGN KEY(sender_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY(receiver_id) REFERENCES users(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS notifications (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id    INTEGER NOT NULL,
        type       TEXT NOT NULL,
        title      TEXT NOT NULL,
        body       TEXT NOT NULL,
        data       TEXT DEFAULT '{}',
        is_read    INTEGER DEFAULT 0,
        created_at TEXT DEFAULT (datetime('now')),
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS blocks (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        blocker_id INTEGER NOT NULL,
        blocked_id INTEGER NOT NULL,
        created_at TEXT DEFAULT (datetime('now')),
        UNIQUE(blocker_id, blocked_id)
    );

    CREATE TABLE IF NOT EXISTS reports (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        reporter_id INTEGER NOT NULL,
        reported_id INTEGER NOT NULL,
        reason      TEXT NOT NULL,
        details     TEXT,
        status      TEXT DEFAULT 'pending',
        created_at  TEXT DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS password_resets (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        email      TEXT NOT NULL,
        token      TEXT NOT NULL,
        expires_at TEXT NOT NULL,
        used       INTEGER DEFAULT 0,
        created_at TEXT DEFAULT (datetime('now'))
    );

    CREATE INDEX IF NOT EXISTS idx_swipes_swiper    ON swipes(swiper_id);
    CREATE INDEX IF NOT EXISTS idx_swipes_swiped    ON swipes(swiped_id);
    CREATE INDEX IF NOT EXISTS idx_matches_users    ON matches(user1_id, user2_id);
    CREATE INDEX IF NOT EXISTS idx_messages_conv    ON messages(conversation_id);
    CREATE INDEX IF NOT EXISTS idx_notifs_user      ON notifications(user_id);
    CREATE INDEX IF NOT EXISTS idx_users_email      ON users(email);
    ");

    // Lightweight schema upgrades for existing databases
    $cols = $pdo->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($cols, 'name');
    if (!in_array('dealbreakers', $colNames, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN dealbreakers TEXT DEFAULT '[]'");
    }
    if (!in_array('relationship_intent', $colNames, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN relationship_intent TEXT DEFAULT 'open'");
    }
    if (!in_array('smoker', $colNames, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN smoker INTEGER DEFAULT 0");
    }
    if (!in_array('heavy_drinker', $colNames, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN heavy_drinker INTEGER DEFAULT 0");
    }
    if (!in_array('has_kids', $colNames, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN has_kids INTEGER DEFAULT 0");
    }
    if (!in_array('pet_allergy', $colNames, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN pet_allergy INTEGER DEFAULT 0");
    }
    if (!in_array('lives_far_away', $colNames, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN lives_far_away INTEGER DEFAULT 0");
    }
    if (!in_array('workaholic', $colNames, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN workaholic INTEGER DEFAULT 0");
    }

    // Normalize existing records
    $pdo->exec("UPDATE users SET relationship_intent = 'open' WHERE relationship_intent IS NULL OR relationship_intent = ''");
    $pdo->exec("UPDATE users SET dealbreakers = '[]' WHERE dealbreakers IS NULL OR dealbreakers = ''");
    $pdo->exec("UPDATE users SET smoker = 0 WHERE smoker IS NULL");
    $pdo->exec("UPDATE users SET heavy_drinker = 0 WHERE heavy_drinker IS NULL");
    $pdo->exec("UPDATE users SET has_kids = 0 WHERE has_kids IS NULL");
    $pdo->exec("UPDATE users SET pet_allergy = 0 WHERE pet_allergy IS NULL");
    $pdo->exec("UPDATE users SET lives_far_away = 0 WHERE lives_far_away IS NULL");
    $pdo->exec("UPDATE users SET workaholic = 0 WHERE workaholic IS NULL");
  
}
