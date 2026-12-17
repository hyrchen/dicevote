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
    $rows = $pdo->query("SELECT p.round_id, p.kind, p.seat, p.submitted_at, p.excluded, p.favorites,
        p.picks, p.draws, p.free, '' AS name FROM players p JOIN rounds r ON p.round_id = r.id
        WHERE r.status = 'open'");
    foreach ($rows as $row) $players[$row['round_id']][] = $row;
}
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$defaults = ['both' => '玩什么，几点见？', 'game' => '这次玩什么？', 'time' => '几点有空？'];
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#F6F4EE">
<title>dicevote · 约时间，选游戏</title>
<link rel="icon" href="<?= dicevote_favicon() ?>">
<script><?= dicevote_theme_boot() ?></script>
<link rel="stylesheet" href="/assets/css/base.css">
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
  <section class="intro">
    <div>
      <h1>玩什么，<br>几点见？</h1>
      <p>和搭子一起选游戏、找出大家都有空的半小时。<br>从这里看结果，投票请用群里的邀请链接。</p>
      <details>
        <summary>投票和计分规则</summary>
        <p>受邀玩家可以划掉不想玩的游戏，按顺序选出心头好，再从剩余游戏里抽三个。普通玩家只挑想看的游戏。</p>
        <p>心头好依次加 12、8、5 分，抽签加 3、2、1 分，划掉减 10 分。普通票加 2、1、1 分，每款游戏累计最多加 6 分。总分还计入口碑分。</p>
        <p>约时间时，受邀玩家每半小时勾选一格，结果页会合并连续的共同空闲时段。</p>
      </details>
    </div>
    <div class="covers" aria-hidden="true">
      <img src="/assets/games/19-1.jpg" alt="">
      <img src="/assets/games/18-1.jpg" alt="">
    </div>
  </section>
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
            $leaders = dicevote_tally($people, $games)['winnerIds'];
            $summary .= $leaders ? ' · 暂列第一：' . implode('、', array_map(static fn($id) => $games[$id]['zh'], $leaders))
                : ' · ' . count(dicevote_decode_list($poll['game_ids'])) . ' 款候选游戏';
        }
    ?>
      <a class="entry" href="<?= $escape(dicevote_public_path($poll)) ?>">
        <div class="when"><time><?= $escape($poll['poll_date']) ?></time><span><?= DICEVOTE_TYPES[$type] ?></span></div>
        <div class="info"><h3><?= $escape($poll['title'] !== '' ? $poll['title'] : $defaults[$type]) ?></h3><p><?= $escape($summary) ?></p></div>
        <strong>看结果 <span aria-hidden="true">→</span></strong>
      </a>
    <?php endforeach; ?>
  </section>
</main>
<div class="toast" id="toast" role="status"></div>
<script src="/assets/js/ui.js"></script>
</body>
</html>
