<?php
/**
 * 表结构。install.php 和 db.php 共用这一份。
 *
 * rounds 是一场投票：同一天每种类型最多一场。
 * players 是票：kind 区分受邀（invite）和普通（guest）。
 */
return [
    // 独立于票保存快照，重投、删票都不改已结算的历史。
    "CREATE TABLE IF NOT EXISTS attendance_sessions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        round_id INT UNSIGNED NOT NULL,
        start_at BIGINT NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'active',
        game VARCHAR(80) NOT NULL,
        grace SMALLINT UNSIGNED NOT NULL,
        early SMALLINT UNSIGNED NOT NULL,
        nudge SMALLINT UNSIGNED NOT NULL,
        urgent SMALLINT UNSIGNED NOT NULL,
        shared TINYINT UNSIGNED NOT NULL DEFAULT 0,
        revision INT UNSIGNED NOT NULL DEFAULT 1,
        closed_at BIGINT NULL,
        KEY by_round (round_id, id), KEY history (status, start_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS attendance_records (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        session_id INT UNSIGNED NOT NULL,
        member_id INT UNSIGNED NOT NULL,
        name VARCHAR(32) NOT NULL,
        expected BIGINT NOT NULL,
        eta BIGINT NULL,
        arrived BIGINT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'waiting',
        reason VARCHAR(160) NOT NULL DEFAULT '',
        nudges INT UNSIGNED NOT NULL DEFAULT 0,
        last_nudge BIGINT NULL,
        delays INT UNSIGNED NOT NULL DEFAULT 0,
        version INT UNSIGNED NOT NULL DEFAULT 1,
        UNIQUE KEY participant (session_id, member_id), KEY personal (member_id, session_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS attendance_events (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        session_id INT UNSIGNED NOT NULL,
        record_id INT UNSIGNED NOT NULL,
        at_time BIGINT NOT NULL,
        actor VARCHAR(40) NOT NULL,
        action VARCHAR(24) NOT NULL,
        detail TEXT NOT NULL,
        KEY timeline (session_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS rounds (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        poll_date DATE NOT NULL,
        type VARCHAR(8) NOT NULL,
        title VARCHAR(80) NOT NULL DEFAULT '',
        status VARCHAR(8) NOT NULL DEFAULT 'open',
        game_ids TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_poll_date_type (poll_date, type)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS games (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        preset TINYINT NOT NULL DEFAULT 0,
        enabled TINYINT NOT NULL DEFAULT 1,
        sort INT UNSIGNED NOT NULL DEFAULT 0,
        details TEXT NOT NULL,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS players (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        round_id INT UNSIGNED NOT NULL,
        seat SMALLINT UNSIGNED NOT NULL,
        name VARCHAR(32) NOT NULL,
        member_id INT UNSIGNED NULL,
        token CHAR(32) NULL,
        kind VARCHAR(8) NOT NULL,
        excluded TEXT NULL,
        drawn TEXT NULL,
        picks TEXT NULL,
        free TEXT NULL,
        favorites TEXT NULL,
        draws INT UNSIGNED NOT NULL DEFAULT 0,
        submitted_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_round_seat (round_id, seat),
        UNIQUE KEY uq_member_vote (round_id, member_id),
        UNIQUE KEY uq_token (token),
        KEY idx_round (round_id, kind)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS scoring (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
        rules TEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    ...(require __DIR__ . '/identity_schema.php'),
    "CREATE TABLE IF NOT EXISTS cache (
        k VARCHAR(64) NOT NULL,
        v LONGTEXT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (k)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
