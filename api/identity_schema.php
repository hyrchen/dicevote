<?php
// 成员与设备跨轮次保留；清空投票只级联删除当轮票与成员的映射。
return [
    "CREATE TABLE IF NOT EXISTS attendance_members (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(32) NOT NULL,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS attendance_devices (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        token_hash BINARY(32) NOT NULL,
        member_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_device_hash (token_hash),
        FOREIGN KEY (member_id) REFERENCES attendance_members(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS attendance_players (
        player_id INT UNSIGNED NOT NULL,
        round_id INT UNSIGNED NOT NULL,
        member_id INT UNSIGNED NOT NULL,
        device_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (player_id),
        UNIQUE KEY uq_round_member (round_id, member_id),
        FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
        FOREIGN KEY (member_id) REFERENCES attendance_members(id),
        FOREIGN KEY (device_id) REFERENCES attendance_devices(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
