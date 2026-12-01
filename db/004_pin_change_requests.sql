-- ============================================================================
-- Pin change requests
--
-- Managers cannot change or remove a published pin directly. Their proposed
-- edit (JSON payload) or deletion is stored here until an administrator
-- approves or rejects it.
-- ============================================================================

CREATE TABLE IF NOT EXISTS location_change_requests (
    request_id    INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    location_id   INT UNSIGNED NOT NULL,
    manager_id    INT NOT NULL,

    request_type   ENUM('update', 'delete') NOT NULL,
    request_payload JSON NULL,

    request_status ENUM('pending', 'approved', 'rejected')
        NOT NULL DEFAULT 'pending',

    reviewed_by   INT NULL,
    review_note   VARCHAR(500) NULL,
    reviewed_at   DATETIME NULL,

    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    KEY idx_change_status (request_status, created_at),
    KEY idx_change_location (location_id),
    KEY idx_change_manager (manager_id),

    CONSTRAINT fk_change_location
        FOREIGN KEY (location_id) REFERENCES locations(location_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_change_manager
        FOREIGN KEY (manager_id) REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_change_reviewed_by
        FOREIGN KEY (reviewed_by) REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
