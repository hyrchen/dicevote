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
      <p>和搭子一起选游戏，找出大家都有空的时间。<br>从这里看结果，投票请用群里的邀请链接。</p>
      <?php endif; ?>
    </div>
    <div class="covers" aria-hidden="true">
      <img src="/assets/games/19-1.jpg" alt="">
      <img src="/assets/games/18-1.jpg" alt="">
    </div>
  </section>
