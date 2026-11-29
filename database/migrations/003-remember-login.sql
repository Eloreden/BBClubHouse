CREATE TABLE IF NOT EXISTS remembered_logins (
 selector CHAR(24) PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL,
 password_fingerprint CHAR(64) NOT NULL,
 expires_at BIGINT NOT NULL,
 renewed_at BIGINT NOT NULL,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX remember_expiry (expires_at),
 INDEX remember_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
