<?php
/**
 * 状态快照：投票页和结果页共用。
 * 成员由会话识别，未登录访客只能查看结果。
 */
require_once __DIR__ . '/lib.php';

$pdo = dicevote_db();
$poll = dicevote_require_poll($pdo, 'read');
$me = dicevote_find_player($pdo, (int) $poll['id']);

dicevote_respond(dicevote_state($pdo, $poll, $me));
