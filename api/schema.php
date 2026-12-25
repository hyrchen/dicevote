<?php
/**
 * SQLite 表结构。install.php 和 db.php 共用这一份。
 *
 * 所有成员登录后都以同等权限参与完整投票；不再区分普通/核心。
 * rounds 是一场投票：同一天每种类型最多一场。
 */
return [
    "CREATE TABLE IF NOT EXISTS members (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL UNIQUE,
        enabled INTEGER NOT NULL DEFAULT 1,
        registered INTEGER NOT NULL DEFAULT 0,
        last_name TEXT NULL,
        pin_hash TEXT NOT NULL
    )",

    "CREATE TABLE IF NOT EXISTS member_sessions (
        token_hash TEXT PRIMARY KEY,
        member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
        expires_at INTEGER NOT NULL
    )",
    "CREATE INDEX IF NOT EXISTS idx_member_sessions_expiry ON member_sessions(expires_at)",
    "CREATE INDEX IF NOT EXISTS idx_member_sessions_member ON member_sessions(member_id)",

    "CREATE TABLE IF NOT EXISTS member_limits (
        bucket TEXT PRIMARY KEY,
        attempts INTEGER NOT NULL,
        expires_at INTEGER NOT NULL
    )",
    "CREATE INDEX IF NOT EXISTS idx_member_limits_expiry ON member_limits(expires_at)",

    // 独立于票保存快照，重投、删票都不改已结算的历史。
    "CREATE TABLE IF NOT EXISTS attendance_sessions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        round_id INTEGER NOT NULL,
        start_at INTEGER NOT NULL,
        status TEXT NOT NULL DEFAULT 'active',
        game TEXT NOT NULL,
        grace INTEGER NOT NULL,
        early INTEGER NOT NULL,
        nudge INTEGER NOT NULL,
        urgent INTEGER NOT NULL,
        shared INTEGER NOT NULL DEFAULT 0,
        revision INTEGER NOT NULL DEFAULT 1,
        closed_at INTEGER NULL
    )",
    "CREATE INDEX IF NOT EXISTS idx_attendance_sessions_round ON attendance_sessions(round_id, id)",
    "CREATE INDEX IF NOT EXISTS idx_attendance_sessions_history ON attendance_sessions(status, start_at)",

    "CREATE TABLE IF NOT EXISTS attendance_records (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        session_id INTEGER NOT NULL,
        member_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        expected INTEGER NOT NULL,
        eta INTEGER NULL,
        arrived INTEGER NULL,
        status TEXT NOT NULL DEFAULT 'waiting',
        reason TEXT NOT NULL DEFAULT '',
        nudges INTEGER NOT NULL DEFAULT 0,
        last_nudge INTEGER NULL,
        delays INTEGER NOT NULL DEFAULT 0,
        version INTEGER NOT NULL DEFAULT 1,
        UNIQUE (session_id, member_id)
    )",
    "CREATE INDEX IF NOT EXISTS idx_attendance_records_personal ON attendance_records(member_id, session_id)",

    "CREATE TABLE IF NOT EXISTS attendance_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        session_id INTEGER NOT NULL,
        record_id INTEGER NOT NULL,
        at_time INTEGER NOT NULL,
        actor TEXT NOT NULL,
        action TEXT NOT NULL,
        detail TEXT NOT NULL
    )",
    "CREATE INDEX IF NOT EXISTS idx_attendance_events_timeline ON attendance_events(session_id, id)",

    "CREATE TABLE IF NOT EXISTS rounds (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        poll_date TEXT NOT NULL,
        type TEXT NOT NULL,
        title TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'open',
        game_ids TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE (poll_date, type)
    )",

    "CREATE TABLE IF NOT EXISTS games (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        preset INTEGER NOT NULL DEFAULT 0,
        enabled INTEGER NOT NULL DEFAULT 1,
        sort INTEGER NOT NULL DEFAULT 0,
        details TEXT NOT NULL
    )",

    "CREATE TABLE IF NOT EXISTS players (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        round_id INTEGER NOT NULL,
        seat INTEGER NOT NULL,
        name TEXT NOT NULL,
        member_id INTEGER NULL,
        token TEXT NULL,
        kind TEXT NOT NULL,
        excluded TEXT NULL,
        drawn TEXT NULL,
        picks TEXT NULL,
        free TEXT NULL,
        favorites TEXT NULL,
        draws INTEGER NOT NULL DEFAULT 0,
        submitted_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE (round_id, seat),
        UNIQUE (round_id, member_id),
        UNIQUE (token)
    )",
    "CREATE INDEX IF NOT EXISTS idx_players_round ON players(round_id, kind)",

    "CREATE TABLE IF NOT EXISTS scoring (
        id INTEGER PRIMARY KEY,
        rules TEXT NOT NULL
    )",

    "CREATE TABLE IF NOT EXISTS cache (
        k TEXT PRIMARY KEY,
        v TEXT NULL,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )",

    // 初始化网页写入的系统设置（管理员口令散列、cookie 密钥等）。
    "CREATE TABLE IF NOT EXISTS settings (
        k TEXT PRIMARY KEY,
        v TEXT NOT NULL
    )",
];
