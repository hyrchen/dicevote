<?php
/**
 * 安装预设。id 上线后不要改，数据库里存的是 id。
 * genre 只写类型，不写「多人 / 合作」这种人人都有的标签。
 * art 是 Steam 商店页的实机截图（assets/games/），空数组表示没有截图，前端画占位图。
 */

function dicevote_presets(): array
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
            'awards' => [
                ['body' => 'tga', 'year' => 2019, 'short' => '最佳独立新作', 'won' => false, 'full' => '2019 年 The Game Awards 最佳独立新作提名'],
            ],
            'rating' => ['heybox' => 9.8, 'votes' => '2.5万', 'steam' => 97, 'ign' => 9],
            'art' => ['/assets/games/1-1.jpg', '/assets/games/1-2.jpg'],
        ],
        2 => [
            'zh' => '大步走', 'en' => 'Big Walk',
            'genre' => ['探索', '解谜'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 1478500,
            'awards' => [
                ['body' => 'tga', 'year' => 2026, 'short' => '最佳多人', 'won' => true, 'full' => '2026 年 The Game Awards 最佳多人游戏'],
                ['body' => 'tga', 'year' => 2026, 'short' => '影响力', 'won' => true, 'full' => '2026 年 The Game Awards Games for Impact'],
                ['body' => 'joystick', 'year' => 2026, 'short' => '评委选择', 'won' => true, 'full' => '2026 年金摇杆奖 Critics Choice'],
            ],
            'rating' => ['heybox' => 9.5, 'votes' => '783', 'steam' => 95, 'ign' => 9],
            'art' => ['/assets/games/2-1.jpg', '/assets/games/2-2.jpg'],
        ],
        3 => [
            'zh' => '博德之门', 'en' => "Baldur's Gate 3",
            'genre' => ['CRPG', '剧情'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 1086940,
            'awards' => [
                ['body' => 'tga', 'year' => 2023, 'short' => '年度游戏', 'won' => true, 'full' => '2023 年 The Game Awards 年度游戏（9 项提名 / 6 项获奖）'],
            ],
            'rating' => ['heybox' => 9.8, 'votes' => '2.1万', 'steam' => 96, 'ign' => 10],
            'art' => ['/assets/games/3-1.jpg', '/assets/games/3-2.jpg'],
        ],
        4 => [
            'zh' => '绝地潜兵', 'en' => 'HELLDIVERS 2',
            'genre' => ['射击', '撤离'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 553850,
            'awards' => [
                ['body' => 'tga', 'year' => 2024, 'short' => '最佳运营', 'won' => true, 'full' => '2024 年 The Game Awards 最佳运营游戏'],
            ],
            'rating' => ['heybox' => 6.6, 'votes' => '1.4万', 'steam' => 74, 'ign' => 9],
            'art' => ['/assets/games/4-1.jpg', '/assets/games/4-2.jpg'],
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
            'awards' => [
                ['body' => 'tga', 'year' => 2016, 'short' => '最佳策略', 'won' => true, 'full' => '2016 年 The Game Awards 最佳策略游戏'],
            ],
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
            'awards' => [
                ['body' => 'tga', 'year' => 2020, 'short' => '最佳出道作', 'won' => true, 'full' => '2020 年 The Game Awards 最佳出道游戏'],
            ],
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


        13 => [
            'zh' => 'The Finals', 'en' => 'THE FINALS',
            'genre' => ['射击', '破坏'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 2073850,
            'rating' => ['heybox' => 7.8, 'votes' => '6122', 'steam' => 78, 'ign' => 8],
            'art' => ['/assets/games/13-1.jpg', '/assets/games/13-2.jpg'],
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
        19 => [
            'zh' => '异星探险家', 'en' => 'ASTRONEER',
            'genre' => ['太空', '建造'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 361420,
            'rating' => ['heybox' => 9, 'votes' => '2535', 'steam' => 92],
            'art' => ['/assets/games/19-1.jpg', '/assets/games/19-2.jpg'],
        ],
        102 => [
            'zh' => '胡闹厨房2', 'en' => 'Overcooked! 2',
            'genre' => ['烹饪模拟', '休闲'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 728880,
            'rating' => ['heybox' => 9.4, 'votes' => '1.3万', 'steam' => 86],
            'art' => ['/assets/games/102-1.jpg', '/assets/games/102-2.jpg'],
        ],
        103 => [
            'zh' => '饥荒联机版', 'en' => "Don't Starve Together",
            'genre' => ['生存', '建造'], 'lang' => '中文', 'dim' => '2D',
            'appid' => 322330,
            'rating' => ['heybox' => 9.5, 'votes' => '3.3万', 'steam' => 92],
            'art' => ['/assets/games/103-1.jpg', '/assets/games/103-2.jpg'],
        ],
        104 => [
            'zh' => '求生之路2', 'en' => 'Left 4 Dead 2',
            'genre' => ['射击', '丧尸'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 550,
            'rating' => ['heybox' => 9.7, 'votes' => '4.2万', 'steam' => 97],
            'art' => ['/assets/games/104-1.jpg', '/assets/games/104-2.jpg'],
        ],
        105 => [
            'zh' => '星露谷物语', 'en' => 'Stardew Valley',
            'genre' => ['农场模拟', '角色扮演'], 'lang' => '中文', 'dim' => '2D',
            'appid' => 413150,
            'rating' => ['heybox' => 9.9, 'votes' => '4.6万', 'steam' => 97],
            'art' => ['/assets/games/105-1.jpg', '/assets/games/105-2.jpg'],
        ],
        106 => [
            'zh' => '英灵神殿', 'en' => 'Valheim',
            'genre' => ['生存', '建造'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 892970,
            'rating' => ['heybox' => 8.3, 'votes' => '2719', 'steam' => 83],
            'art' => ['/assets/games/106-1.jpg', '/assets/games/106-2.jpg'],
        ],
        107 => [
            'zh' => '鹅鸭杀', 'en' => 'Goose Goose Duck',
            'genre' => ['社交推理', '休闲'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 1568590,
            'rating' => ['heybox' => 9.2, 'votes' => '1.4万', 'steam' => 83],
            'art' => ['/assets/games/107-1.jpg', '/assets/games/107-2.jpg'],
        ],
        108 => [
            'zh' => '超级鸡马', 'en' => 'Ultimate Chicken Horse',
            'genre' => ['平台跳跃', '派对'], 'lang' => '中文', 'dim' => '2D',
            'appid' => 386940,
            'rating' => ['heybox' => 9.5, 'votes' => '2138', 'steam' => 94],
            'art' => ['/assets/games/108-1.jpg', '/assets/games/108-2.jpg'],
        ],
        109 => [
            'zh' => '人类一败涂地', 'en' => 'Human: Fall Flat',
            'genre' => ['平台解谜', '物理'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 477160,
            'rating' => ['heybox' => 9.4, 'votes' => '2.7万', 'steam' => 93],
            'art' => ['/assets/games/109-1.jpg', '/assets/games/109-2.jpg'],
        ],
        110 => [
            'zh' => '怪物猎人：世界', 'en' => 'Monster Hunter: World',
            'genre' => ['动作角色扮演', '狩猎'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 582010,
            'rating' => ['heybox' => 9.4, 'votes' => '6.7万', 'steam' => 85],
            'art' => ['/assets/games/110-1.jpg', '/assets/games/110-2.jpg'],
        ],
        111 => [
            'zh' => '僵尸毁灭工程', 'en' => 'Project Zomboid',
            'genre' => ['生存', '角色扮演'], 'lang' => '中文', 'dim' => '2D',
            'appid' => 108600,
            'rating' => ['heybox' => 9.2, 'votes' => '7324', 'steam' => 86],
            'art' => ['/assets/games/111-1.jpg', '/assets/games/111-2.jpg'],
        ],
        112 => [
            'zh' => '传送门2', 'en' => 'Portal 2',
            'genre' => ['解谜', '第一人称'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 620,
            'rating' => ['heybox' => 9.8, 'votes' => '9875', 'steam' => 98],
            'art' => ['/assets/games/112-1.jpg', '/assets/games/112-2.jpg'],
        ],
        113 => [
            'zh' => '幻兽帕鲁', 'en' => 'Palworld',
            'genre' => ['生存', '生物收集'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 1623730,
            'rating' => ['heybox' => 9.3, 'votes' => '4.7万', 'steam' => 92],
            'art' => ['/assets/games/113-1.jpg', '/assets/games/113-2.jpg'],
        ],
        114 => [
            'zh' => '木筏求生', 'en' => 'Raft',
            'genre' => ['生存', '建造'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 648800,
            'rating' => ['heybox' => 8.7, 'votes' => '8685', 'steam' => 86],
            'art' => ['/assets/games/114-1.jpg', '/assets/games/114-2.jpg'],
        ],
        115 => [
            'zh' => '幸福工厂', 'en' => 'Satisfactory',
            'genre' => ['工厂建造', '自动化'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 526870,
            'rating' => ['heybox' => 9.5, 'votes' => '2140', 'steam' => 93],
            'art' => ['/assets/games/115-1.jpg', '/assets/games/115-2.jpg'],
        ],
        116 => [
            'zh' => 'UNFIT Demo', 'en' => 'UNFIT Demo',
            'genre' => ['派对', '乱斗'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 5671900,
            'rating' => ['steam' => 81],
            'art' => ['/assets/games/116-1.jpg', '/assets/games/116-2.jpg'],
        ],
        117 => [
            'zh' => 'PEAK', 'en' => 'PEAK',
            'genre' => ['攀爬', '冒险'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 3527290,
            'rating' => ['heybox' => 8.8, 'votes' => '4955', 'steam' => 84],
            'art' => ['/assets/games/117-1.jpg', '/assets/games/117-2.jpg'],
        ],
        118 => [
            'zh' => 'R.E.P.O.', 'en' => 'R.E.P.O.',
            'genre' => ['恐怖', '搜刮'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 3241660,
            'rating' => ['heybox' => 9.3, 'votes' => '3330', 'steam' => 92],
            'art' => ['/assets/games/118-1.jpg', '/assets/games/118-2.jpg'],
        ],
        119 => [
            'zh' => '链在一起', 'en' => 'Chained Together',
            'genre' => ['攀爬', '冒险'], 'lang' => '英文', 'dim' => '3D',
            'appid' => 2567870,
            'rating' => ['heybox' => 9.3, 'votes' => '5201', 'steam' => 88],
            'art' => ['/assets/games/119-1.jpg', '/assets/games/119-2.jpg'],
        ],
        120 => [
            'zh' => '一起开火车！', 'en' => 'Unrailed!',
            'genre' => ['建造', '休闲'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 1016920,
            'rating' => ['heybox' => 8.7, 'votes' => '993', 'steam' => 89],
            'art' => ['/assets/games/120-1.jpg', '/assets/games/120-2.jpg'],
        ],
        121 => [
            'zh' => 'PICO PARK', 'en' => 'PICO PARK',
            'genre' => ['解谜', '平台跳跃'], 'lang' => '英文', 'dim' => '2D',
            'appid' => 1509960,
            'rating' => ['heybox' => 9.1, 'votes' => '1108', 'steam' => 90],
            'art' => ['/assets/games/121-1.jpg', '/assets/games/121-2.jpg'],
        ],
        122 => [
            'zh' => '密室逃脱模拟器', 'en' => 'Escape Simulator',
            'genre' => ['解谜', '密室逃脱'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 1435790,
            'rating' => ['heybox' => 8.8, 'votes' => '587', 'steam' => 87],
            'art' => ['/assets/games/122-1.jpg', '/assets/games/122-2.jpg'],
        ],
        123 => [
            'zh' => '暗黑潜水员', 'en' => 'Murky Divers',
            'genre' => ['恐怖', '潜水'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 2963880,
            'rating' => ['heybox' => 7.3, 'votes' => '30', 'steam' => 75],
            'art' => ['/assets/games/123-1.jpg', '/assets/games/123-2.jpg'],
        ],
        124 => [
            'zh' => '我们到了吗？(房车还在那里)', 'en' => 'RV There Yet?',
            'genre' => ['驾驶', '冒险'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 3949040,
            'rating' => ['heybox' => 7.8, 'votes' => '560', 'steam' => 73],
            'art' => ['/assets/games/124-1.jpg', '/assets/games/124-2.jpg'],
        ],
        125 => [
            'zh' => 'The Headliners', 'en' => 'The Headliners',
            'genre' => ['恐怖', '冒险'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 3059070,
            'rating' => ['heybox' => 7.1, 'votes' => '29', 'steam' => 85],
            'art' => ['/assets/games/125-1.jpg', '/assets/games/125-2.jpg'],
        ],
        126 => [
            'zh' => '机械狂欢', 'en' => 'Machine Party',
            'genre' => ['派对', '恐怖'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 4108000,
            'rating' => ['heybox' => 8.6, 'votes' => '966', 'steam' => 89],
            'art' => ['/assets/games/126-1.jpg', '/assets/games/126-2.jpg'],
        ],
        127 => [
            'zh' => '勇敢者之试炼 : Invokyr', 'en' => 'Invokyr',
            'genre' => ['恐怖', '桌游'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 3883570,
            'rating' => ['heybox' => 8.8, 'votes' => '214', 'steam' => 86],
            'art' => ['/assets/games/127-1.jpg', '/assets/games/127-2.jpg'],
        ],
        128 => [
            'zh' => '背刺派对', 'en' => 'Twisted Party',
            'genre' => ['派对', '恐怖'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 4332910,
            'rating' => ['steam' => 55],
            'art' => ['/assets/games/128-1.jpg', '/assets/games/128-2.jpg'],
        ],
        129 => [
            'zh' => 'BOMBANANA!', 'en' => 'BOMBANANA!',
            'genre' => ['解谜', '沟通'], 'lang' => '中文', 'dim' => '3D',
            'appid' => 4656000,
            'rating' => ['heybox' => 9.4, 'votes' => '568', 'steam' => 97],
            'art' => ['/assets/games/129-1.jpg', '/assets/games/129-2.jpg'],
        ],
    ];

    return $games;
}
