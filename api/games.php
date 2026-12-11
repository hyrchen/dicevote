<?php
/**
 * 游戏清单。id 上线后不要改，数据库里存的是 id。
 * genre 只写类型，不写「多人 / 合作」这种人人都有的标签。
 * art 是 Steam 商店页的实机截图（assets/games/），空数组表示没有截图，前端画占位图。
 */

function dicevote_games(): array
{
    static $games = null;
    if ($games !== null) {
        return $games;
    }

    $games = [
        1 => [
            'zh' => '杀戮尖塔', 'en' => 'Slay the Spire',
            'genre' => ['卡牌构筑', 'Roguelike'], 'lang' => '中文', 'dim' => '2D',
            'appid' => 646570,
            'tga' => ['won' => false, 'short' => '提名', 'full' => '2019 年 The Game Awards 最佳独立新作提名'],
            'rating' => ['heybox' => 9.8, 'votes' => '2.5万', 'steam' => 97, 'ign' => 9],
            'art' => ['/assets/games/1-1.jpg', '/assets/games/1-2.jpg'],
        ],
        2 => [
            'zh' => '大步走', 'en' => 'Big Walk',
            'genre' => ['探索', '解谜'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 1478500,
            'rating' => ['heybox' => 9.5, 'votes' => '783', 'steam' => 95, 'ign' => 9],
            'art' => ['/assets/games/2-1.jpg', '/assets/games/2-2.jpg'],
        ],
        3 => [
            'zh' => '博德之门', 'en' => "Baldur's Gate 3",
            'genre' => ['CRPG', '剧情'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 1086940,
            'tga' => ['won' => true, 'short' => '年度游戏', 'full' => '2023 年 The Game Awards 年度游戏（9 项提名 / 6 项获奖）'],
            'rating' => ['heybox' => 9.8, 'votes' => '2.1万', 'steam' => 96, 'ign' => 10],
            'art' => ['/assets/games/3-1.jpg', '/assets/games/3-2.jpg'],
        ],
        4 => [
            'zh' => '绝地潜兵', 'en' => 'HELLDIVERS 2',
            'genre' => ['射击', '撤离'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 553850,
            'tga' => ['won' => true, 'short' => '最佳运营', 'full' => '2024 年 The Game Awards 最佳运营游戏'],
            'rating' => ['heybox' => 6.6, 'votes' => '1.4万', 'steam' => 74, 'ign' => 9],
            'art' => ['/assets/games/4-1.jpg', '/assets/games/4-2.jpg'],
        ],
        5 => [
            'zh' => '七日杀', 'en' => '7 Days to Die',
            'genre' => ['生存', '建造'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 251570,
            'rating' => ['heybox' => 8.8, 'votes' => '1.4万', 'steam' => 87, 'ign' => 4.9],
            'art' => ['/assets/games/5-1.jpg', '/assets/games/5-2.jpg'],
        ],
        6 => [
            'zh' => '机器人角斗场', 'en' => 'Clone Drone in the Danger Zone',
            'genre' => ['动作格斗', '体素'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 597170,
            'rating' => ['heybox' => 9.4, 'votes' => '592', 'steam' => 96],
            'art' => ['/assets/games/6-1.jpg', '/assets/games/6-2.jpg'],
        ],
        7 => [
            'zh' => '文明6', 'en' => 'Civilization VI',
            'genre' => ['回合策略', '4X'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 289070,
            'tga' => ['won' => true, 'short' => '最佳策略', 'full' => '2016 年 The Game Awards 最佳策略游戏'],
            'rating' => ['heybox' => 9.5, 'votes' => '3.4万', 'steam' => 86, 'ign' => 9.4],
            'art' => ['/assets/games/7-1.jpg', '/assets/games/7-2.jpg'],
        ],
        8 => [
            'zh' => '群星', 'en' => 'Stellaris',
            'genre' => ['太空大战略', '4X'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 281990,
            'rating' => ['heybox' => 9.4, 'votes' => '1.1万', 'steam' => 85, 'ign' => 6.3],
            'art' => ['/assets/games/8-1.jpg', '/assets/games/8-2.jpg'],
        ],
        9 => [
            'zh' => '恐鬼症', 'en' => 'Phasmophobia',
            'genre' => ['恐怖', '调查'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 739630,
            'tga' => ['won' => true, 'short' => '最佳出道作', 'full' => '2020 年 The Game Awards 最佳出道游戏'],
            'rating' => ['heybox' => 9, 'votes' => '5286', 'steam' => 94],
            'art' => ['/assets/games/9-1.jpg', '/assets/games/9-2.jpg'],
        ],
        10 => [
            'zh' => '致命公司', 'en' => 'Lethal Company',
            'genre' => ['恐怖', '搜刮'], 'lang' => '英文', 'dim' => '3D',
            'appid' => 1966720,
            'rating' => ['heybox' => 9.5, 'votes' => '4531', 'steam' => 96, 'ign' => 7],
            'art' => ['/assets/games/10-1.jpg', '/assets/games/10-2.jpg'],
        ],
        11 => [
            'zh' => '漫威争锋', 'en' => 'Marvel Rivals',
            'genre' => ['英雄射击', '竞技'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 2767030,
            'rating' => ['heybox' => 6.9, 'votes' => '3651', 'steam' => 74, 'ign' => 8],
            'art' => ['/assets/games/11-1.jpg', '/assets/games/11-2.jpg'],
        ],
        12 => [
            'zh' => '守望先锋', 'en' => 'Overwatch 2',
            'genre' => ['英雄射击', '竞技'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 2357570,
            'tga' => ['won' => true, 'short' => '年度游戏', 'full' => '2016 年 The Game Awards 年度游戏（当届 4 项获奖）'],
            'rating' => ['heybox' => 2.4, 'votes' => '2.0万', 'steam' => 32, 'ign' => 8],
            'art' => ['/assets/games/12-1.jpg', '/assets/games/12-2.jpg'],
        ],
        13 => [
            'zh' => 'The Finals', 'en' => 'THE FINALS',
            'genre' => ['射击', '破坏'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 2073850,
            'rating' => ['heybox' => 7.8, 'votes' => '6122', 'steam' => 78, 'ign' => 8],
            'art' => ['/assets/games/13-1.jpg', '/assets/games/13-2.jpg'],
        ],
        14 => [
            'zh' => '战锤40K', 'en' => 'Warhammer 40,000',
            'genre' => ['动作射击', '恐怖'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 1361210,
            'rating' => ['heybox' => 6.7, 'votes' => '2966', 'steam' => 72, 'ign' => 8],
            'art' => ['/assets/games/14-1.jpg', '/assets/games/14-2.jpg'],
        ],
        15 => [
            'zh' => '深岩银河', 'en' => 'Deep Rock Galactic',
            'genre' => ['采矿', '射击'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 548430,
            'rating' => ['heybox' => 9.6, 'votes' => '1.0万', 'steam' => 97, 'ign' => 9],
            'art' => ['/assets/games/15-1.jpg', '/assets/games/15-2.jpg'],
        ],
        16 => [
            'zh' => '泰拉瑞亚', 'en' => 'Terraria',
            'genre' => ['沙盒', '生存'], 'lang' => '中文', 'dim' => '2D',
            'appid' => 105600,
            'rating' => ['heybox' => 9.8, 'votes' => '3.9万', 'steam' => 97, 'ign' => 9],
            'art' => ['/assets/games/16-1.jpg', '/assets/games/16-2.jpg'],
        ],
        17 => [
            'zh' => '我的世界', 'en' => 'Minecraft',
            'genre' => ['沙盒', '建造'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 0,
            'rating' => ['ign' => 9],
            'art' => ['/assets/games/17-1.jpg', '/assets/games/17-2.jpg'],
        ],
        18 => [
            'zh' => '猛兽派对', 'en' => 'Party Animals',
            'genre' => ['派对', '乱斗'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 1260320,
            'tga' => ['won' => false, 'short' => '提名', 'full' => '2023 年 The Game Awards 最佳家庭游戏提名'],
            'rating' => ['heybox' => 7.7, 'votes' => '9167', 'steam' => 81, 'ign' => 7],
            'art' => ['/assets/games/18-1.jpg', '/assets/games/18-2.jpg'],
        ],
        19 => [
            'zh' => '异星探险家', 'en' => 'ASTRONEER',
            'genre' => ['太空', '建造'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 361420,
            'rating' => ['heybox' => 9, 'votes' => '2535', 'steam' => 92],
            'art' => ['/assets/games/19-1.jpg', '/assets/games/19-2.jpg'],
        ],
    ];

    return $games;
}

/** 给前端的列表形态 */
function dicevote_games_list(): array
{
    $out = [];
    foreach (dicevote_games() as $id => $game) {
        $out[] = ['id' => $id] + $game;
    }
    return $out;
}
