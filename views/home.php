<?php
if (!isset($path) || $path !== '/') {
    http_response_code(404);
    exit;
}
$pdo = dicevote_db();
// 首页不取邀请链接和个人令牌。一次读取开启场次的计分数据，避免逐场查询。
$polls = $pdo->query("SELECT id, poll_date, type, title, game_ids FROM rounds
    WHERE status = 'open' ORDER BY poll_date DESC, type DESC")->fetchAll();
$players = [];
$games = [];
if ($polls) {
    $games = dicevote_games($pdo);
    $rules = dicevote_score_rules($pdo);
    $rows = $pdo->query("SELECT p.round_id, p.kind, p.seat, p.submitted_at, p.excluded, p.favorites,
        p.picks, p.draws, p.free, '' AS name FROM players p JOIN rounds r ON p.round_id = r.id
        WHERE r.status = 'open'");
    foreach ($rows as $row) $players[$row['round_id']][] = $row;
}
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#F6F4EE">
<title>dicevote</title>
<link rel="icon" href="<?= dicevote_favicon() ?>">
<script><?= dicevote_theme_boot() ?></script>
<link rel="stylesheet" href="/assets/css/base.css">
<link rel="stylesheet" href="/assets/css/intro.css">
<link rel="stylesheet" href="/assets/css/home.css">
</head>
<body data-dock="0">
<header class="topbar">
  <a class="brand" href="/"><span class="brand-mark"></span><b>dicevote</b></a>
  <div class="topbar-right">
    <a href="/admin" class="admin-link">管理后台</a>
    <?php require __DIR__ . '/theme-button.php'; ?>
  </div>
</header>
<main class="shell">
  <?php require __DIR__ . '/intro.php'; ?>
  <section aria-labelledby="open">
    <h2 id="open">进行中的投票 <span><?= count($polls) ?> 场</span></h2>
    <?php if (!$polls): ?>
      <p class="nothing">暂时没有开启的投票。发起人开场后，这里就能看到结果。</p>
    <?php endif; ?>
    <?php foreach ($polls as $poll):
        $type = $poll['type'];
        $people = $players[$poll['id']] ?? [];
        $summary = count($people) . ' 人领票 · ' . count(array_filter($people, 'dicevote_is_submitted')) . ' 票已交';
        if ($type === 'time') {
            $summary .= ' · ' . dicevote_availability($people)['filled'] . ' 人填了时间';
        } else {
            $leaders = dicevote_tally($people, $games, $rules)['winnerIds'];
            $summary .= $leaders ? ' · 暂列第一：' . implode('、', array_map(static fn($id) => $games[$id]['zh'], $leaders))
                : ' · ' . count(dicevote_decode_list($poll['game_ids'])) . ' 款候选游戏';
        }
    ?>
      <a class="entry" href="<?= $escape(dicevote_public_path($poll)) ?>">
        <div class="when"><time><?= $escape($poll['poll_date']) ?></time><span><?= DICEVOTE_TYPES[$type] ?></span></div>
        <div class="info"><h3><?= $escape($poll['title'] !== '' ? $poll['title'] : DICEVOTE_QUESTIONS[$type]) ?></h3><p><?= $escape($summary) ?></p></div>
        <strong>看结果 <span aria-hidden="true">→</span></strong>
      </a>
    <?php endforeach; ?>
  </section>
</main>
<div class="toast" id="toast" role="status"></div>
<script src="/assets/js/ui.js"></script>
</body>
</html>
