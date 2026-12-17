<?php
if (!isset($path) || $path !== '/') {
    http_response_code(404);
    exit;
}
$pdo = dicevote_db();
// 一次读取开启场次的计分数据，避免逐场查询。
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
$page = 'home';
$title = 'dicevote';
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#F6F4EE">
<title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
<link rel="icon" href="<?= dicevote_favicon() ?>">
<script><?= dicevote_theme_boot() ?></script>
<link rel="stylesheet" href="/assets/css/base.css?v=2">
<link rel="stylesheet" href="/assets/css/intro.css?v=2">
<link rel="stylesheet" href="/assets/css/home.css?v=2">
<link rel="stylesheet" href="/assets/css/members.css">
</head>
<body data-dock="0">
<?php require __DIR__ . '/topbar.php'; ?>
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
      <article class="entry member-entry">
        <div class="when"><time><?= $escape($poll['poll_date']) ?></time><span><?= DICEVOTE_TYPES[$type] ?></span></div>
        <div class="info"><h3><?= $escape($poll['title'] !== '' ? $poll['title'] : DICEVOTE_QUESTIONS[$type]) ?></h3><p><?= $escape($summary) ?></p></div>
        <div class="member-entry-links">
          <a href="<?= $escape(dicevote_public_path($poll)) ?>#result">看结果</a>
          <a href="<?= $escape(dicevote_public_path($poll)) ?>"><strong>参与投票 <span aria-hidden="true">→</span></strong></a>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
</main>
<div class="toast" id="toast" role="status"></div>
<script src="/assets/js/ui.js"></script>
<script src="/assets/js/members.js"></script>
</body>
</html>
