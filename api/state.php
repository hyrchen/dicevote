<?php
/**
 * 状态快照：投票页和结果页共用。
 * 日期和令牌来自链接，服务端按令牌判断你是受邀、普通还是围观。
 */
require_once __DIR__ . '/lib.php';

$pdo = gn_db();
$poll = gn_require_poll($pdo);
$kind = gn_token_kind($poll, gn_request_token());
$me = gn_find_player($pdo, (int) $poll['id'], gn_token());

gn_respond(gn_state($pdo, $poll, $me, $kind));
