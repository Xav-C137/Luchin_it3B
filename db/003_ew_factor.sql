-- ============================================================================
-- Ew Factor: locations, comfort rooms, ratings, governance, and moderation
-- Target: MySQL 8 / MariaDB 10.4+
--
-- Design notes
--   * One row in `locations` = one Leaflet pin (building, venue, or site).
--   * One row in `comfort_rooms` = one physical restroom at that location.
--   * `comfort_rooms` caches avg_ew_score / rating_count / last_rated_at so
--     map queries never need to aggregate `ew_ratings` at request time.
--   * Triggers keep those cached columns in sync on rating insert/update/delete.
--   * `ew_score` is 1-10 where 10 is the most "ew".
--   * odor_level / cleanliness_level are optional 1-5 checks where higher is
--     also worse (1 = fine, 5 = catastrophic).
--
-- This file is safe to re-run: tables use IF NOT EXISTS, triggers are dropped
-- and recreated, and demo rows are guarded by NOT EXISTS checks.
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- Users: suspension state managed by administrators via moderation_actions
-- ----------------------------------------------------------------------------
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS user_status ENUM('active', 'suspended')
        NOT NULL DEFAULT 'active',
    ADD COLUMN IF NOT EXISTS user_suspended_until DATETIME NULL,
    ADD COLUMN IF NOT EXISTS user_suspension_reason VARCHAR(255) NULL;

-- ----------------------------------------------------------------------------
-- Locations: a single map pin per building / venue / site
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS locations (
    location_id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    location_name        VARCHAR(120) NOT NULL,
    location_slug        VARCHAR(140) NOT NULL,
    location_description VARCHAR(500) NULL,
    location_address     VARCHAR(255) NOT NULL,
    location_category    ENUM('mall', 'park', 'transport', 'school', 'government', 'office', 'other')
        NOT NULL DEFAULT 'other',

    latitude             DECIMAL(10, 8) NOT NULL,
    longitude            DECIMAL(11, 8) NOT NULL,

    location_status      ENUM('active', 'pending', 'flagged', 'archived')
        NOT NULL DEFAULT 'active',

    created_by           INT NULL,
    created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uq_locations_slug (location_slug),
    KEY idx_locations_status (location_status),
    KEY idx_locations_latitude (latitude),
    KEY idx_locations_longitude (longitude),
    KEY idx_locations_category (location_category),

    CONSTRAINT fk_locations_created_by
        FOREIGN KEY (created_by) REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    CONSTRAINT chk_locations_latitude
        CHECK (latitude BETWEEN -90 AND 90),
    CONSTRAINT chk_locations_longitude
        CHECK (longitude BETWEEN -180 AND 180)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Comfort rooms: men's / women's / all-gender / family rooms per location
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS comfort_rooms (
    comfort_room_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    location_id     INT UNSIGNED NOT NULL,

    room_type       ENUM('mens', 'womens', 'all_gender', 'family') NOT NULL,
    room_label      VARCHAR(60) NOT NULL DEFAULT '',
    room_floor      VARCHAR(30) NULL,

    room_status     ENUM('active', 'closed', 'maintenance', 'archived')
        NOT NULL DEFAULT 'active',

    -- Cached aggregates (maintained by triggers below)
    avg_ew_score    DECIMAL(4, 2) NULL,
    rating_count    INT UNSIGNED NOT NULL DEFAULT 0,
    last_rated_at   DATETIME(6) NULL,

    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uq_rooms_location_type_label (location_id, room_type, room_label),
    KEY idx_rooms_status (room_status),
    KEY idx_rooms_avg_score (avg_ew_score),

    CONSTRAINT fk_comfort_rooms_location
        FOREIGN KEY (location_id) REFERENCES locations(location_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT chk_comfort_rooms_avg
        CHECK (avg_ew_score IS NULL OR avg_ew_score BETWEEN 1 AND 10)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Ratings: unlimited timestamped "ew" ratings per comfort room
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ew_ratings (
    rating_id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    comfort_room_id  INT UNSIGNED NOT NULL,
    user_id          INT NOT NULL,

    ew_score         TINYINT UNSIGNED NOT NULL,
    has_soap         TINYINT(1) NOT NULL DEFAULT 0,
    has_tissue       TINYINT(1) NOT NULL DEFAULT 0,
    odor_level       TINYINT UNSIGNED NULL,
    cleanliness_level TINYINT UNSIGNED NULL,

    rating_note      VARCHAR(560) NULL,
    is_visible       TINYINT(1) NOT NULL DEFAULT 1,

    -- High-precision timestamp so ordering is stable at scale
    rated_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),

    KEY idx_ratings_room_time (comfort_room_id, rated_at),
    KEY idx_ratings_user_time (user_id, rated_at),
    KEY idx_ratings_visible_score (is_visible, ew_score),

    CONSTRAINT fk_ew_ratings_room
        FOREIGN KEY (comfort_room_id) REFERENCES comfort_rooms(comfort_room_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_ew_ratings_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT chk_ew_ratings_score
        CHECK (ew_score BETWEEN 1 AND 10),
    CONSTRAINT chk_ew_ratings_odor
        CHECK (odor_level IS NULL OR odor_level BETWEEN 1 AND 5),
    CONSTRAINT chk_ew_ratings_cleanliness
        CHECK (cleanliness_level IS NULL OR cleanliness_level BETWEEN 1 AND 5)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- Covering index for the aggregate recalculations performed by the triggers
ALTER TABLE ew_ratings
    ADD INDEX IF NOT EXISTS idx_ratings_room_visible_time_score
        (comfort_room_id, is_visible, rated_at, ew_score);

-- ----------------------------------------------------------------------------
-- Cached aggregate maintenance
--
-- Triggers are created at the end of this file, after the bulk seed inserts.
-- MariaDB forbids a trigger from updating a table that the invoking statement
-- also reads (error 1442), and the seed INSERT ... SELECT reads comfort_rooms.
-- Dropping them here also makes the migration safe to re-run.
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_ew_ratings_after_insert;
DROP TRIGGER IF EXISTS trg_ew_ratings_after_update;
DROP TRIGGER IF EXISTS trg_ew_ratings_after_delete;

-- ----------------------------------------------------------------------------
-- Flags: users report abusive or fake ratings/locations
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS review_flags (
    flag_id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,

    rating_id       BIGINT UNSIGNED NULL,
    location_id     INT UNSIGNED NULL,
    flagged_by      INT NOT NULL,

    flag_reason     ENUM('abusive', 'fake', 'spam', 'off_topic', 'other')
        NOT NULL DEFAULT 'other',
    flag_details    VARCHAR(500) NULL,
    flag_status     ENUM('pending', 'reviewed', 'dismissed', 'actioned')
        NOT NULL DEFAULT 'pending',

    reviewed_by     INT NULL,
    reviewed_at     DATETIME NULL,
    resolution_note VARCHAR(500) NULL,

    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_flags_rating_by_user (rating_id, flagged_by),
    UNIQUE KEY uq_flags_location_by_user (location_id, flagged_by),
    KEY idx_flags_status (flag_status, created_at),
    KEY idx_flags_rating (rating_id),
    KEY idx_flags_location (location_id),

    CONSTRAINT fk_flags_rating
        FOREIGN KEY (rating_id) REFERENCES ew_ratings(rating_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_flags_location
        FOREIGN KEY (location_id) REFERENCES locations(location_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_flags_flagged_by
        FOREIGN KEY (flagged_by) REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_flags_reviewed_by
        FOREIGN KEY (reviewed_by) REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    CONSTRAINT chk_flags_single_target
        CHECK (rating_id IS NOT NULL OR location_id IS NOT NULL)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Manager assignments: managers request locations; admins approve/revoke
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS location_manager_assignments (
    assignment_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    location_id   INT UNSIGNED NOT NULL,
    manager_id    INT NOT NULL,
    requested_by  INT NULL,

    assignment_status ENUM('pending', 'approved', 'rejected', 'revoked')
        NOT NULL DEFAULT 'pending',

    request_note  VARCHAR(500) NULL,
    review_note   VARCHAR(500) NULL,

    requested_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by   INT NULL,
    reviewed_at   DATETIME NULL,
    revoked_at    DATETIME NULL,

    KEY idx_assignments_location_status (location_id, assignment_status),
    KEY idx_assignments_manager_status (manager_id, assignment_status),
    KEY idx_assignments_status (assignment_status, requested_at),

    CONSTRAINT fk_assignments_location
        FOREIGN KEY (location_id) REFERENCES locations(location_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_assignments_manager
        FOREIGN KEY (manager_id) REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_assignments_requested_by
        FOREIGN KEY (requested_by) REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_assignments_reviewed_by
        FOREIGN KEY (reviewed_by) REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Manager responses / maintenance updates (only for approved assignments)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS manager_responses (
    response_id      INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    location_id      INT UNSIGNED NOT NULL,
    manager_id       INT NULL,
    rating_id        BIGINT UNSIGNED NULL,

    response_type    ENUM('response', 'maintenance_update')
        NOT NULL DEFAULT 'response',
    response_message TEXT NOT NULL,

    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    KEY idx_responses_location_time (location_id, created_at),
    KEY idx_responses_manager (manager_id),

    CONSTRAINT fk_responses_location
        FOREIGN KEY (location_id) REFERENCES locations(location_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_responses_manager
        FOREIGN KEY (manager_id) REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_responses_rating
        FOREIGN KEY (rating_id) REFERENCES ew_ratings(rating_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Moderation audit trail: suspensions, removals, assignment decisions, etc.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS moderation_actions (
    moderation_action_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    admin_id             INT NULL,

    target_user_id       INT NULL,
    rating_id            BIGINT UNSIGNED NULL,
    location_id          INT UNSIGNED NULL,
    assignment_id        INT UNSIGNED NULL,

    action_type ENUM(
        'suspend_user', 'unsuspend_user', 'warn_user',
        'remove_rating', 'restore_rating',
        'approve_location', 'reject_location', 'archive_location',
        'approve_assignment', 'reject_assignment', 'revoke_assignment',
        'dismiss_flag', 'resolve_flag'
    ) NOT NULL,

    action_reason VARCHAR(500) NULL,
    action_notes  TEXT NULL,
    expires_at    DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    KEY idx_moderation_admin (admin_id, created_at),
    KEY idx_moderation_user (target_user_id, created_at),
    KEY idx_moderation_type (action_type, created_at),

    CONSTRAINT fk_moderation_admin
        FOREIGN KEY (admin_id) REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_moderation_target_user
        FOREIGN KEY (target_user_id) REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_moderation_rating
        FOREIGN KEY (rating_id) REFERENCES ew_ratings(rating_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_moderation_location
        FOREIGN KEY (location_id) REFERENCES locations(location_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_moderation_assignment
        FOREIGN KEY (assignment_id) REFERENCES location_manager_assignments(assignment_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Demo seed data
-- Demo accounts all use the existing password hash (plaintext: password123).
-- ============================================================================

INSERT INTO users (user_email, user_username, user_password, user_role)
SELECT x.email, x.username, x.password, x.role
FROM (
    SELECT 'skeptic@example.com' AS email, 'skeptic' AS username,
           '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO' AS password,
           'user' AS role
    UNION ALL
    SELECT 'user2@example.com', 'user2',
           '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO',
           'user'
    UNION ALL
    SELECT 'manager2@example.com', 'manager2',
           '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO',
           'manager'
) x
WHERE NOT EXISTS (
    SELECT 1 FROM users u
    WHERE u.user_email = x.email OR u.user_username = x.username
);

-- Demo pins, rooms, ratings, assignments, and responses were removed.
-- Campus pins are now created by managers and approved by administrators.


-- ----------------------------------------------------------------------------
-- Cached aggregate maintenance (created after the seed data on purpose)
-- ----------------------------------------------------------------------------
CREATE TRIGGER trg_ew_ratings_after_insert
AFTER INSERT ON ew_ratings
FOR EACH ROW
UPDATE comfort_rooms cr
SET
    avg_ew_score = (
        SELECT ROUND(AVG(r.ew_score), 2)
        FROM ew_ratings r
        WHERE r.comfort_room_id = cr.comfort_room_id
          AND r.is_visible = 1
    ),
    rating_count = (
        SELECT COUNT(*)
        FROM ew_ratings r
        WHERE r.comfort_room_id = cr.comfort_room_id
          AND r.is_visible = 1
    ),
    last_rated_at = (
        SELECT MAX(r.rated_at)
        FROM ew_ratings r
        WHERE r.comfort_room_id = cr.comfort_room_id
          AND r.is_visible = 1
    )
WHERE cr.comfort_room_id = NEW.comfort_room_id;

CREATE TRIGGER trg_ew_ratings_after_update
AFTER UPDATE ON ew_ratings
FOR EACH ROW
UPDATE comfort_rooms cr
SET
    avg_ew_score = (
        SELECT ROUND(AVG(r.ew_score), 2)
        FROM ew_ratings r
        WHERE r.comfort_room_id = cr.comfort_room_id
          AND r.is_visible = 1
    ),
    rating_count = (
        SELECT COUNT(*)
        FROM ew_ratings r
        WHERE r.comfort_room_id = cr.comfort_room_id
          AND r.is_visible = 1
    ),
    last_rated_at = (
        SELECT MAX(r.rated_at)
        FROM ew_ratings r
        WHERE r.comfort_room_id = cr.comfort_room_id
          AND r.is_visible = 1
    )
WHERE cr.comfort_room_id IN (OLD.comfort_room_id, NEW.comfort_room_id);

CREATE TRIGGER trg_ew_ratings_after_delete
AFTER DELETE ON ew_ratings
FOR EACH ROW
UPDATE comfort_rooms cr
SET
    avg_ew_score = (
        SELECT ROUND(AVG(r.ew_score), 2)
        FROM ew_ratings r
        WHERE r.comfort_room_id = cr.comfort_room_id
          AND r.is_visible = 1
    ),
    rating_count = (
        SELECT COUNT(*)
        FROM ew_ratings r
        WHERE r.comfort_room_id = cr.comfort_room_id
          AND r.is_visible = 1
    ),
    last_rated_at = (
        SELECT MAX(r.rated_at)
        FROM ew_ratings r
        WHERE r.comfort_room_id = cr.comfort_room_id
          AND r.is_visible = 1
    )
WHERE cr.comfort_room_id = OLD.comfort_room_id;

-- One-time consistency pass for any pre-existing ratings
UPDATE comfort_rooms cr
LEFT JOIN (
    SELECT
        comfort_room_id,
        ROUND(AVG(ew_score), 2) AS avg_score,
        COUNT(*) AS total,
        MAX(rated_at) AS latest
    FROM ew_ratings
    WHERE is_visible = 1
    GROUP BY comfort_room_id
) r ON r.comfort_room_id = cr.comfort_room_id
SET
    cr.avg_ew_score = r.avg_score,
    cr.rating_count = COALESCE(r.total, 0),
    cr.last_rated_at = r.latest;
