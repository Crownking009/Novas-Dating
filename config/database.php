<?php
/**
 * Novas Dating — SQLite Database Configuration
 * Works on any cPanel shared hosting with PHP 7.4+
 */

define('DB_PATH', getenv('DB_PATH') ?: __DIR__ . '/../data/Novas Dating.db');
define('UPLOAD_PATH', getenv('UPLOAD_PATH') ?: __DIR__ . '/../uploads/');
define('JWT_SECRET', getenv('JWT_SECRET') ?: 'Novas Dating_secret_change_this_in_production_' . gethostname());
define('JWT_EXPIRY', getenv('JWT_EXPIRY') ?: 86400 * 30); // 30 days
define('MAX_PHOTO_SIZE', getenv('MAX_PHOTO_SIZE') ?: 5 * 1024 * 1024); // 5MB
define('ALLOWED_PHOTO_TYPES', getenv('ALLOWED_PHOTO_TYPES') ? explode(',', getenv('ALLOWED_PHOTO_TYPES')) : ['image/jpeg','image/png','image/webp','image/gif']);
define('APP_VERSION', getenv('APP_VERSION') ?: '1.0.0');
define('APP_NAME', getenv('APP_NAME') ?: 'Novas Dating');

class Database {
    private static ?PDO $instance = null;

    public static function get(): PDO {
        if (self::$instance === null) {
            $dir = dirname(DB_PATH);
            if (!is_dir($dir)) mkdir($dir, 0755, true);

            self::$instance = new PDO('sqlite:' . DB_PATH, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);

            // Performance pragmas
            self::$instance->exec("PRAGMA journal_mode = WAL");
            self::$instance->exec("PRAGMA foreign_keys = ON");
            self::$instance->exec("PRAGMA synchronous = NORMAL");
            self::$instance->exec("PRAGMA cache_size = 10000");

            self::migrate(self::$instance);
        }
        return self::$instance;
    }

    private static function migrate(PDO $db): void {
        $db->exec("
        CREATE TABLE IF NOT EXISTS users (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            uuid        TEXT    UNIQUE NOT NULL,
            first_name  TEXT    NOT NULL,
            last_name   TEXT    NOT NULL,
            email       TEXT    UNIQUE NOT NULL,
            password    TEXT    NOT NULL,
            phone       TEXT,
            dob         TEXT,
            gender      TEXT    DEFAULT 'prefer_not_to_say',
            orientation TEXT    DEFAULT 'straight',
            city        TEXT,
            country     TEXT,
            bio         TEXT,
            height      TEXT,
            education   TEXT,
            religion    TEXT,
            rel_status  TEXT    DEFAULT 'single',
            looking_for TEXT    DEFAULT '[]',
            dealbreakers TEXT   DEFAULT '[]',
            relationship_intent TEXT DEFAULT 'open',
            interested_in TEXT  DEFAULT 'everyone',
            smoker INTEGER DEFAULT 0,
            heavy_drinker INTEGER DEFAULT 0,
            has_kids INTEGER DEFAULT 0,
            pet_allergy INTEGER DEFAULT 0,
            lives_far_away INTEGER DEFAULT 0,
            workaholic INTEGER DEFAULT 0,
            age_min     INTEGER DEFAULT 18,
            age_max     INTEGER DEFAULT 50,
            max_distance INTEGER DEFAULT 100,
            interests   TEXT    DEFAULT '[]',
            avatar      TEXT,
            is_verified INTEGER DEFAULT 0,
            is_active   INTEGER DEFAULT 1,
            is_admin    INTEGER DEFAULT 0,
            is_premium  INTEGER DEFAULT 1,
            coins       INTEGER DEFAULT 500,
            boost_until TEXT,
            last_seen   TEXT    DEFAULT (datetime('now')),
            latitude    REAL,
            longitude   REAL,
            created_at  TEXT    DEFAULT (datetime('now')),
            updated_at  TEXT    DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS photos (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            filename   TEXT    NOT NULL,
            is_main    INTEGER DEFAULT 0,
            order_num  INTEGER DEFAULT 0,
            created_at TEXT    DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS swipes (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            swiper_id  INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            swiped_id  INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            direction  TEXT    NOT NULL CHECK(direction IN ('like','pass','superlike')),
            created_at TEXT    DEFAULT (datetime('now')),
            UNIQUE(swiper_id, swiped_id)
        );

        CREATE TABLE IF NOT EXISTS matches (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            user1_id   INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            user2_id   INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            created_at TEXT    DEFAULT (datetime('now')),
            UNIQUE(user1_id, user2_id)
        );

        CREATE TABLE IF NOT EXISTS messages (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            match_id    INTEGER NOT NULL REFERENCES matches(id) ON DELETE CASCADE,
            sender_id   INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            content     TEXT,
            type        TEXT    DEFAULT 'text' CHECK(type IN ('text','gift','image','voice')),
            gift_type   TEXT,
            is_read     INTEGER DEFAULT 0,
            created_at  TEXT    DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS gifts (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            sender_id   INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            receiver_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            gift_type   TEXT    NOT NULL,
            coins_cost  INTEGER DEFAULT 0,
            created_at  TEXT    DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS blocks (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            blocker_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            blocked_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            created_at TEXT    DEFAULT (datetime('now')),
            UNIQUE(blocker_id, blocked_id)
        );

        CREATE TABLE IF NOT EXISTS reports (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            reporter_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            reported_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            reason      TEXT    NOT NULL,
            details     TEXT,
            status      TEXT    DEFAULT 'pending',
            created_at  TEXT    DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS notifications (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            type       TEXT    NOT NULL,
            title      TEXT    NOT NULL,
            body       TEXT,
            data       TEXT    DEFAULT '{}',
            is_read    INTEGER DEFAULT 0,
            created_at TEXT    DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS boosts (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            expires_at TEXT    NOT NULL,
            created_at TEXT    DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS password_resets (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            email      TEXT    NOT NULL,
            token      TEXT    NOT NULL,
            expires_at TEXT    NOT NULL,
            used       INTEGER DEFAULT 0,
            created_at TEXT    DEFAULT (datetime('now'))
        );

        CREATE INDEX IF NOT EXISTS idx_swipes_swiper  ON swipes(swiper_id);
        CREATE INDEX IF NOT EXISTS idx_swipes_swiped  ON swipes(swiped_id);
        CREATE INDEX IF NOT EXISTS idx_matches_user1  ON matches(user1_id);
        CREATE INDEX IF NOT EXISTS idx_matches_user2  ON matches(user2_id);
        CREATE INDEX IF NOT EXISTS idx_messages_match ON messages(match_id);
        CREATE INDEX IF NOT EXISTS idx_notif_user     ON notifications(user_id);
        CREATE INDEX IF NOT EXISTS idx_users_email    ON users(email);
        ");

        // Lightweight schema upgrades for existing databases
        $cols = $db->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_ASSOC);
        $colNames = array_column($cols, 'name');
        if (!in_array('dealbreakers', $colNames, true)) {
            $db->exec("ALTER TABLE users ADD COLUMN dealbreakers TEXT DEFAULT '[]'");
        }
        if (!in_array('relationship_intent', $colNames, true)) {
            $db->exec("ALTER TABLE users ADD COLUMN relationship_intent TEXT DEFAULT 'open'");
        }
        if (!in_array('smoker', $colNames, true)) {
            $db->exec("ALTER TABLE users ADD COLUMN smoker INTEGER DEFAULT 0");
        }
        if (!in_array('heavy_drinker', $colNames, true)) {
            $db->exec("ALTER TABLE users ADD COLUMN heavy_drinker INTEGER DEFAULT 0");
        }
        if (!in_array('has_kids', $colNames, true)) {
            $db->exec("ALTER TABLE users ADD COLUMN has_kids INTEGER DEFAULT 0");
        }
        if (!in_array('pet_allergy', $colNames, true)) {
            $db->exec("ALTER TABLE users ADD COLUMN pet_allergy INTEGER DEFAULT 0");
        }
        if (!in_array('lives_far_away', $colNames, true)) {
            $db->exec("ALTER TABLE users ADD COLUMN lives_far_away INTEGER DEFAULT 0");
        }
        if (!in_array('workaholic', $colNames, true)) {
            $db->exec("ALTER TABLE users ADD COLUMN workaholic INTEGER DEFAULT 0");
        }

        // Normalize existing records
        $db->exec("UPDATE users SET relationship_intent = 'open' WHERE relationship_intent IS NULL OR relationship_intent = ''");
        $db->exec("UPDATE users SET dealbreakers = '[]' WHERE dealbreakers IS NULL OR dealbreakers = ''");
        $db->exec("UPDATE users SET smoker = 0 WHERE smoker IS NULL");
        $db->exec("UPDATE users SET heavy_drinker = 0 WHERE heavy_drinker IS NULL");
        $db->exec("UPDATE users SET has_kids = 0 WHERE has_kids IS NULL");
        $db->exec("UPDATE users SET pet_allergy = 0 WHERE pet_allergy IS NULL");
        $db->exec("UPDATE users SET lives_far_away = 0 WHERE lives_far_away IS NULL");
        $db->exec("UPDATE users SET workaholic = 0 WHERE workaholic IS NULL");

        // Super Like quota columns
        if (!in_array('super_likes_today', $colNames, true)) {
            $db->exec("ALTER TABLE users ADD COLUMN super_likes_today INTEGER DEFAULT 0");
        }
        if (!in_array('super_likes_reset', $colNames, true)) {
            $db->exec("ALTER TABLE users ADD COLUMN super_likes_reset TEXT DEFAULT (date('now'))");
        }

        // Daily reset for free users
        $db->exec("UPDATE users SET super_likes_today = 0, super_likes_reset = date('now') WHERE super_likes_reset < date('now') OR super_likes_reset IS NULL");
    }
}

