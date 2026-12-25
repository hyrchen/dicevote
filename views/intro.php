  <section class="intro">
    <div>
      <?php if ($page === 'poll' && $type !== 'both'): ?>
      <h1><?= DICEVOTE_QUESTIONS[$type] ?></h1>
      <?php else: ?>
      <h1>玩什么？<br>几点玩？</h1>
      <?php endif; ?>
      <?php if ($page === 'poll'): ?>
      <p id="joinLede"></p>
      <?php else: ?>
      <p>和搭子一起选游戏，找出大家都有空的时间。<br>选择一场投票，填写问卷或查看结果。</p>
      <?php endif; ?>
    </div>
    <div class="covers" aria-hidden="true">
      <img src="/assets/games/19-1.jpg" alt="">
      <img src="/assets/games/102-1.jpg" alt="">
    </div>
  </section>
