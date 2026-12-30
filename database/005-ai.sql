CREATE TABLE IF NOT EXISTS nwcm_e_profiles (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, owner_id BIGINT UNSIGNED NOT NULL,
 purpose ENUM('admin','chatbot') NOT NULL,
 provider VARCHAR(20) NOT NULL, route ENUM('chat','responses') NOT NULL, model VARCHAR(120) NOT NULL,
 secret_blob VARBINARY(2048) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 0,
 input_bytes INT UNSIGNED NOT NULL, output_tokens INT UNSIGNED NOT NULL,
 profile_day_tokens BIGINT UNSIGNED NOT NULL, actor_day_tokens BIGINT UNSIGNED NOT NULL,
 profile_day_requests INT UNSIGNED NOT NULL, actor_day_requests INT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(owner_id) REFERENCES nwcm_users(id), UNIQUE(owner_id,purpose)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS nwcm_e_daily (
 profile_id BIGINT UNSIGNED NOT NULL, day_utc DATE NOT NULL, actor_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 used_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0, reserved_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
 requests INT UNSIGNED NOT NULL DEFAULT 0, last_at DATETIME NULL,
 PRIMARY KEY(profile_id,day_utc,actor_hash), FOREIGN KEY(profile_id) REFERENCES nwcm_e_profiles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS nwcm_e_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, profile_id BIGINT UNSIGNED NOT NULL, actor_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 idem CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 day_utc DATE NOT NULL, provider VARCHAR(20) NOT NULL, route VARCHAR(15) NOT NULL, model VARCHAR(120) NOT NULL,
 state ENUM('reserved','ok','refused','unknown','reconciled') NOT NULL DEFAULT 'reserved', reason VARCHAR(40) NOT NULL DEFAULT '',
 reserved_tokens BIGINT UNSIGNED NOT NULL, input_tokens BIGINT UNSIGNED NULL, output_tokens BIGINT UNSIGNED NULL, charged_tokens BIGINT UNSIGNED NULL,
 http_status INT UNSIGNED NULL, provider_request_id VARCHAR(128) NULL, result_blob MEDIUMBLOB NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, finished_at DATETIME NULL, expires_at DATETIME NOT NULL,
 UNIQUE(profile_id,actor_hash,idem), INDEX(profile_id,state,created_at), FOREIGN KEY(profile_id) REFERENCES nwcm_e_profiles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
