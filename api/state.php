<?php
/**
 * 状态快照：投票页和结果页共用。
 * 日期和令牌来自链接，服务端按令牌判断你是受邀、普通还是围观。
 */
require_once __DIR__ . '/lib.php';

$pdo = dicevote_db();
$poll = dicevote_require_poll($pdo, 'read');
$kind = dicevote_token_kind($poll, dicevote_request_token());
$me = dicevote_find_player($pdo, (int) $poll['id'], dicevote_token());

dicevote_respond(dicevote_state($pdo, $poll, $me, $kind));
