<?php
// 公开码不用于登录凭证；选票和档案始终关联内部成员 ID。
return [
    "CREATE TABLE IF NOT EXISTS members (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        code CHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        name VARCHAR(32) NOT NULL,
        role ENUM('core','normal') NOT NULL DEFAULT 'normal',
        enabled TINYINT UNSIGNED NOT NULL DEFAULT 1,
        registered TINYINT UNSIGNED NOT NULL DEFAULT 0,
        last_name VARCHAR(32) NULL,
        pin_hash VARCHAR(255) NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_member_code (code),
        UNIQUE KEY uq_member_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS member_sessions (
        token_hash BINARY(32) NOT NULL,
        member_id INT UNSIGNED NOT NULL,
        expires_at BIGINT NOT NULL,
        PRIMARY KEY (token_hash),
        KEY by_expiry (expires_at),
        KEY by_member (member_id),
        FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS member_limits (
        bucket BINARY(32) NOT NULL,
        attempts INT UNSIGNED NOT NULL,
        expires_at BIGINT NOT NULL,
        PRIMARY KEY (bucket),
        KEY by_expiry (expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
