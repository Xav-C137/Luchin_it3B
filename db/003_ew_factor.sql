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

-- Locations (one pin each)
INSERT INTO locations (
    location_name, location_slug, location_description, location_address,
    location_category, latitude, longitude, created_by
)
SELECT
    x.name, x.slug, x.description, x.address,
    x.category, x.latitude, x.longitude,
    (SELECT user_id FROM users WHERE user_username = 'admin' LIMIT 1)
FROM (
    SELECT
        'Rizal Park Public Restrooms' AS name,
        'rizal-park' AS slug,
        'A national landmark with restrooms that have seen things.' AS description,
        'Rizal Park, Ermita, Manila' AS address,
        'park' AS category,
        14.58310000 AS latitude,
        120.97940000 AS longitude
    UNION ALL
    SELECT
        'Intramuros Plaza Comfort Rooms',
        'intramuros',
        'History on the walls. Some of it is not in the exhibits.',
        'Plaza Roma, Intramuros, Manila',
        'park',
        14.58960000,
        120.97470000
    UNION ALL
    SELECT
        'SM Mall of Asia',
        'sm-moa',
        'Escalator budget: enormous. Restroom budget: theoretical.',
        'Seaside Blvd, Pasay City',
        'mall',
        14.53520000,
        120.98220000
    UNION ALL
    SELECT
        'UP Diliman Campus',
        'up-diliman',
        'Where bright minds meet questionable plumbing.',
        'Diliman, Quezon City',
        'school',
        14.65380000,
        121.06850000
    UNION ALL
    SELECT
        'Cubao MRT Station',
        'cubao-mrt',
        'Peak-hour crowd control, peak-hour aroma.',
        'Aurora Blvd, Cubao, Quezon City',
        'transport',
        14.61810000,
        121.05290000
    UNION ALL
    SELECT
        'Manila City Hall',
        'manila-city-hall',
        'Civic pride, but make it damp.',
        'Padre Burgos Ave, Ermita, Manila',
        'government',
        14.58970000,
        120.98170000
) x
WHERE NOT EXISTS (
    SELECT 1 FROM locations l WHERE l.location_slug = x.slug
);

-- Comfort rooms (at least men's and women's; some all-gender/family)
INSERT INTO comfort_rooms (location_id, room_type, room_label, room_floor)
SELECT l.location_id, x.room_type, x.room_label, x.room_floor
FROM (
    SELECT 'rizal-park' AS slug, 'mens' AS room_type, 'Main' AS room_label, 'Ground floor' AS room_floor
    UNION ALL SELECT 'rizal-park', 'womens', 'Main', 'Ground floor'
    UNION ALL SELECT 'intramuros', 'mens', 'Plaza', 'Ground floor'
    UNION ALL SELECT 'intramuros', 'womens', 'Plaza', 'Ground floor'
    UNION ALL SELECT 'sm-moa', 'mens', 'North Wing', 'Level 1'
    UNION ALL SELECT 'sm-moa', 'womens', 'North Wing', 'Level 1'
    UNION ALL SELECT 'sm-moa', 'all_gender', 'Cinema Level', 'Level 3'
    UNION ALL SELECT 'sm-moa', 'family', 'North Wing', 'Level 2'
    UNION ALL SELECT 'up-diliman', 'mens', 'Main Library', 'Ground floor'
    UNION ALL SELECT 'up-diliman', 'womens', 'Main Library', 'Ground floor'
    UNION ALL SELECT 'up-diliman', 'all_gender', 'CS Complex', '2nd floor'
    UNION ALL SELECT 'cubao-mrt', 'mens', 'Station', 'Concourse'
    UNION ALL SELECT 'cubao-mrt', 'womens', 'Station', 'Concourse'
    UNION ALL SELECT 'manila-city-hall', 'mens', 'Lobby', 'Ground floor'
    UNION ALL SELECT 'manila-city-hall', 'womens', 'Lobby', 'Ground floor'
    UNION ALL SELECT 'manila-city-hall', 'all_gender', 'Annex', '3rd floor'
) x
JOIN locations l ON l.location_slug = x.slug
WHERE NOT EXISTS (
    SELECT 1 FROM comfort_rooms cr
    WHERE cr.location_id = l.location_id
      AND cr.room_type = x.room_type
      AND cr.room_label = x.room_label
);

-- Ratings (the triggers update comfort_rooms aggregates automatically)
INSERT INTO ew_ratings (
    comfort_room_id, user_id, ew_score, has_soap, has_tissue,
    odor_level, cleanliness_level, rating_note, rated_at
)
SELECT
    cr.comfort_room_id, u.user_id, x.ew_score, x.has_soap, x.has_tissue,
    x.odor_level, x.cleanliness_level, x.note,
    DATE_SUB(NOW(6), INTERVAL x.minutes_ago MINUTE)
FROM (
    SELECT 'user' AS username, 'rizal-park' AS slug, 'mens' AS room_type, 'Main' AS room_label,
           9 AS ew_score, 0 AS has_soap, 0 AS has_tissue, 5 AS odor_level, 5 AS cleanliness_level,
           'The soap dispenser is a monument to empty promises.' AS note, 180 AS minutes_ago
    UNION ALL SELECT 'user', 'rizal-park', 'womens', 'Main', 7, 1, 0, 4, 4, 'Tissue dispenser empty. Bold design choice.', 175
    UNION ALL SELECT 'user2', 'rizal-park', 'mens', 'Main', 8, 0, 1, 5, 4, 'Smelled like a gym bag that gave up.', 120
    UNION ALL SELECT 'skeptic', 'rizal-park', 'womens', 'Main', 6, 1, 1, 3, 3, 'Clean enough if you do not look directly at anything.', 60
    UNION ALL SELECT 'user', 'rizal-park', 'mens', 'Main', 10, 0, 0, 5, 5, 'Five stars for the echo. Zero for the hygiene.', 30
    UNION ALL SELECT 'manager', 'intramuros', 'mens', 'Plaza', 7, 0, 0, 4, 4, 'Historic atmosphere. Unfortunately.', 300
    UNION ALL SELECT 'user', 'intramuros', 'womens', 'Plaza', 5, 1, 1, 2, 2, 'Surprisingly fine. Suspiciously fine.', 240
    UNION ALL SELECT 'manager2', 'intramuros', 'mens', 'Plaza', 8, 0, 1, 5, 3, 'The air freshener is fighting a losing war.', 200
    UNION ALL SELECT 'user2', 'sm-moa', 'mens', 'North Wing', 3, 1, 1, 1, 2, 'Mall budget clearly went to the escalators.', 400
    UNION ALL SELECT 'user', 'sm-moa', 'womens', 'North Wing', 4, 1, 1, 2, 2, 'Acceptable. I have seen worse. I have also seen better.', 360
    UNION ALL SELECT 'skeptic', 'sm-moa', 'family', 'North Wing', 2, 1, 1, 1, 1, 'Suspiciously immaculate. Someone cares.', 300
    UNION ALL SELECT 'user2', 'sm-moa', 'all_gender', 'Cinema Level', 6, 1, 0, 3, 4, 'Cinema floor. Sticky in a way that raised questions.', 280
    UNION ALL SELECT 'admin', 'up-diliman', 'mens', 'Main Library', 9, 0, 0, 5, 5, 'The floor was sticky. The walls had opinions.', 500
    UNION ALL SELECT 'user', 'up-diliman', 'womens', 'Main Library', 7, 1, 0, 3, 4, 'Soap present but spiritually absent.', 460
    UNION ALL SELECT 'manager', 'up-diliman', 'all_gender', 'CS Complex', 8, 0, 1, 4, 4, 'The automatic light gave up before I did.', 420
    UNION ALL SELECT 'user2', 'cubao-mrt', 'mens', 'Station', 10, 0, 0, 5, 5, 'Would rate zero but the scale is optimistic.', 700
    UNION ALL SELECT 'skeptic', 'cubao-mrt', 'womens', 'Station', 9, 0, 0, 5, 5, 'The smell has a smell.', 650
    UNION ALL SELECT 'user', 'cubao-mrt', 'mens', 'Station', 8, 0, 0, 4, 5, 'Maintenance update: still horrifying.', 500
    UNION ALL SELECT 'manager2', 'manila-city-hall', 'mens', 'Lobby', 7, 1, 1, 4, 3, 'Civic pride, but make it damp.', 800
    UNION ALL SELECT 'user2', 'manila-city-hall', 'womens', 'Lobby', 6, 1, 0, 3, 3, 'Tissue economy in shambles.', 750
    UNION ALL SELECT 'admin', 'manila-city-hall', 'all_gender', 'Annex', 5, 1, 1, 2, 3, 'Adequate. The bar was underground.', 700
    UNION ALL SELECT 'skeptic', 'sm-moa', 'womens', 'North Wing', 3, 1, 1, 1, 1, 'I have no notes. This is deeply unsettling.', 90
) x
JOIN users u ON u.user_username = x.username
JOIN locations l ON l.location_slug = x.slug
JOIN comfort_rooms cr
    ON cr.location_id = l.location_id
   AND cr.room_type = x.room_type
   AND cr.room_label = x.room_label
WHERE NOT EXISTS (
    SELECT 1 FROM ew_ratings r
    WHERE r.comfort_room_id = cr.comfort_room_id
      AND r.user_id = u.user_id
      AND r.rating_note = x.note
);

-- Manager assignments: approved, pending, and revoked examples
INSERT INTO location_manager_assignments (
    location_id, manager_id, requested_by, assignment_status,
    request_note, review_note, requested_at, reviewed_by, reviewed_at, revoked_at
)
SELECT
    l.location_id, m.user_id, m.user_id, x.assignment_status,
    x.request_note, x.review_note,
    DATE_SUB(NOW(), INTERVAL x.requested_days_ago DAY),
    CASE WHEN x.assignment_status IN ('approved', 'rejected') THEN a.user_id ELSE NULL END,
    CASE WHEN x.assignment_status IN ('approved', 'rejected')
         THEN DATE_SUB(NOW(), INTERVAL x.reviewed_days_ago DAY) ELSE NULL END,
    CASE WHEN x.assignment_status = 'revoked'
         THEN DATE_SUB(NOW(), INTERVAL x.revoked_days_ago DAY) ELSE NULL END
FROM (
    SELECT 'manager' AS username, 'rizal-park' AS slug, 'approved' AS assignment_status,
           'Requesting oversight of the Rizal Park restrooms.' AS request_note,
           'Approved after review.' AS review_note,
           30 AS requested_days_ago, 29 AS reviewed_days_ago, NULL AS revoked_days_ago
    UNION ALL
    SELECT 'manager', 'intramuros', 'approved',
           'Requesting oversight of the Intramuros plaza restrooms.',
           'Approved.', 28, 27, NULL
    UNION ALL
    SELECT 'manager2', 'sm-moa', 'pending',
           'Requesting oversight of the MOA restrooms.',
           NULL, 2, NULL, NULL
    UNION ALL
    SELECT 'manager2', 'cubao-mrt', 'revoked',
           'Requesting oversight of the Cubao MRT restrooms.',
           'Revoked after repeated missed maintenance updates.',
           10, 9, 8
) x
JOIN users m ON m.user_username = x.username
JOIN users a ON a.user_username = 'admin'
JOIN locations l ON l.location_slug = x.slug
WHERE NOT EXISTS (
    SELECT 1 FROM location_manager_assignments ama
    WHERE ama.location_id = l.location_id
      AND ama.manager_id = m.user_id
      AND ama.assignment_status = x.assignment_status
);

-- Manager responses / maintenance updates
INSERT INTO manager_responses (
    location_id, manager_id, rating_id, response_type, response_message, created_at
)
SELECT
    l.location_id, m.user_id, NULL, x.response_type, x.response_message,
    DATE_SUB(NOW(), INTERVAL x.days_ago DAY)
FROM (
    SELECT 'rizal-park' AS slug, 'manager' AS username,
           'maintenance_update' AS response_type,
           'Soap restocked at 8:14 AM. We will not discuss what was in the dispenser before that.' AS response_message,
           1 AS days_ago
    UNION ALL
    SELECT 'rizal-park', 'manager', 'response',
           'We have escalated the echo to management. It remains uncooperative.',
           0
    UNION ALL
    SELECT 'intramuros', 'manager', 'maintenance_update',
           'Air freshener replaced with something that at least fights back.',
           3
) x
JOIN users m ON m.user_username = x.username
JOIN locations l ON l.location_slug = x.slug
WHERE NOT EXISTS (
    SELECT 1 FROM manager_responses mr
    WHERE mr.location_id = l.location_id
      AND mr.response_message = x.response_message
);

-- A sample flag on a suspiciously positive review
INSERT INTO review_flags (
    rating_id, location_id, flagged_by, flag_reason, flag_details, created_at
)
SELECT r.rating_id, NULL, u.user_id, 'fake',
       'Suspiciously positive. Probably management.',
       DATE_SUB(NOW(), INTERVAL 1 DAY)
FROM ew_ratings r
JOIN users u ON u.user_username = 'user'
WHERE r.rating_note = 'Clean enough if you do not look directly at anything.'
  AND NOT EXISTS (
      SELECT 1 FROM review_flags f
      WHERE f.rating_id = r.rating_id
        AND f.flagged_by = u.user_id
  );

-- An example moderation audit entry for the approved Rizal Park assignment
INSERT INTO moderation_actions (
    admin_id, target_user_id, location_id, assignment_id,
    action_type, action_reason, created_at
)
SELECT
    a.user_id, m.user_id, ama.location_id, ama.assignment_id,
    'approve_assignment', 'Manager credentials verified.',
    ama.reviewed_at
FROM location_manager_assignments ama
JOIN users a ON a.user_username = 'admin'
JOIN users m ON m.user_id = ama.manager_id
WHERE ama.assignment_status = 'approved'
  AND EXISTS (
      SELECT 1 FROM locations l
      WHERE l.location_id = ama.location_id AND l.location_slug = 'rizal-park'
  )
  AND NOT EXISTS (
      SELECT 1 FROM moderation_actions ma
      WHERE ma.assignment_id = ama.assignment_id
        AND ma.action_type = 'approve_assignment'
  );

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
