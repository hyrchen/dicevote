<div align="center">
  <img src="./assets/logo.svg" alt="dicevote" width="96" />
  <h1>dicevote</h1>
  <p>给固定搭子群用的多人游戏投票工具，划掉不想玩的、挑出心头好，抽签定出这次玩什么</p>
</div>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.0+-777BB4?style=flat-square&amp;logo=php&amp;logoColor=white" alt="PHP 8.0+" />
  <img src="https://img.shields.io/badge/MySQL-5.7+-4479A1?style=flat-square&amp;logo=mysql&amp;logoColor=white" alt="MySQL 5.7+" />
  <img src="https://img.shields.io/badge/JavaScript-ES2020-F7DF1E?style=flat-square&amp;logo=javascript&amp;logoColor=black" alt="JavaScript ES5" />
</p>

<p align="center">
  <a href="https://github.com/hyrchen/dicevote/blob/main/LICENSE"><img src="https://img.shields.io/github/license/hyrchen/dicevote?color=10b981" alt="License" /></a>
</p>

---

## ✨ 为什么做这个项目

几个人约一晚上玩什么，常常卡在「都行」和「随便」上。丢进群里问，意见散在几十条消息里，没人说得清最后定了哪个，也记不住谁当时说了想玩什么。

这个工具把这件事收敛成一次投票：每个人先划掉绝对不想碰的，再挑出最想玩的几个，抽签给出候选，最后按加权分数排出顺序。时间和结果都在一个页面上，不用再翻聊天记录。

- 固定搭子群每周约时间，提前几天把候选丢进去，各自有空时填完
- 人数较多时用普通链接让外围的人也表态，受邀的人负责划掉和排优先级
- 想让大家重新表态时，后台点一下清空重投，链接保持不变

## 📸 截图预览

划掉不想玩的，已排除的卡片会整张压暗并盖一个戳：

![投票页](./assets/screenshots/vote.png)

结果页把第一名、时间表和排名放在一起，每个人的票也能逐条展开：

![结果页](./assets/screenshots/result.png)

## 🚀 核心能力

- 分档邀请：受邀和普通两种链接，受邀的人按场次类型参与，普通的人只挑想看的
- 划掉机制：先排除绝对不想玩的，划掉同时扣分，避免反复出现同样的结果
- 心头好排序：按第 1 / 2 / 3 顺位分别计分，抽签结果只作参考不决定胜负
- 抽签动画：从候选池里随机抽三个，有翻牌和卡片墙动效
- 时间表：按半小时一格标记各自有空的时段，自动合并成连续区间并算出全员都有空的时间
- 结果实时刷新：结果页自动轮询，票数变化不用手动刷新
- 深浅色主题：浅色、深色、跟随系统三档，右上角一个按钮切换
- 后台管理：管理游戏库、选择候选游戏、开关场次、复制链接、查看投票人、清空重投或删除整场
- 公开首页：列出所有手动开启的投票，点击场次查看只读结果

## ⚡ 快速开始

### 📋 前置要求

- PHP 8.0 或更高版本，需要 `pdo_mysql` 扩展
- MySQL 5.7 或更高版本（MariaDB 10.2+ 同样可用）
- 支持 PHP 的 Web 服务器，例如 nginx + PHP-FPM 或 Apache

### 📦 安装与运行

本版仅支持全新安装，请使用空数据库，不迁移旧表或旧链接。把仓库放到站点根目录，让 `index.php` 作为入口。数据库连接和后台口令在 `api/config.php` 里，都可以用环境变量覆盖：

```bash
export DICEVOTE_DB_HOST=127.0.0.1
export DICEVOTE_DB_PORT=3306
export DICEVOTE_DB_NAME=dicevote
export DICEVOTE_DB_USER=dicevote
export DICEVOTE_DB_PASS=your-password
export DICEVOTE_ADMIN_TOKEN=your-admin-token
```

然后访问 `install.php` 完成建库建表，页面会逐项列出检查结果。部署完成后可以删掉这个文件。

本地快速试跑时，也可以用 PHP 内置服务器：

```bash
php -S 127.0.0.1:8000 index.php
```

项目使用伪静态：`/p/<日期>/<类型>/`、`/admin` 这些地址在磁盘上并不存在，需要把请求转交给 `index.php` 处理。nginx 默认不会这么做，不加规则会直接 404。在站点的 `server` 块里加上：

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

用 1Panel、宝塔这类面板时，不用手动改配置文件，在站点的「伪静态」设置里填入上面这段内容即可，保存后重新加载 nginx 生效。Apache 环境改用 `.htaccess`：

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ index.php [L]
</IfModule>
```

## 📖 使用说明

### 🎬 开一场投票

访问 `/admin`，使用 `api/config.php` 中的 `admin_token` 登录（登录态保留 7 天）。选择日期、类型，可选填标题。每个日期最多开三场，每种类型各一场，停票后仍占用该类型。

- 游戏 + 时间（`both`）：受邀玩家投游戏后可以填时间，也可跳过时间。
- 仅游戏（`game`）：抽签后直接看排名，不收集时间。
- 仅时间（`time`）：受邀玩家至少选择一个时段，提交后直接看时间表，不生成普通链接。

含游戏的场次默认勾选全部启用游戏，至少选 3 款。点击「生成投票」后，将受邀链接发给参与者；普通链接只用于挑想看的游戏。首页 `/` 只链接到公开结果 `/p/<日期>/<类型>/`，不会公开投票链接。停止投票后首页不再显示该场，原链接仍能看结果，重新开放后可以继续投票。

### 🗳️ 参与投票

以「游戏 + 时间」受邀链接为例：

1. 领票，填一个 1 到 12 个字的名字
2. 划掉不想玩的，数量有上限
3. 挑出心头好，最多 3 个
4. 抽签，从剩下的游戏里随机抽 3 个
5. 标记自己有空的半小时时段

每一步都能返回上一步修改，中途离开会自动保存草稿。

### 🔄 改票与重投

投完之后，通过受邀链接在结果页点「改票」或「修改时间」。在后台点「清空选票」，只清空对应场次的票并保留链接；点「删除这一场」则连同链接一起移除。

## 🧠 功能细节

### 🧮 计分规则

以下是默认计分规则，可在后台修改：

```text
心头好 12 / 8 / 5  +  抽签 3 / 2 / 1  +  普通 2 / 1 / 1（上限 6）  +  口碑 0~10  −  划掉 10
```

心头好按顺位计分，与有没有抽到无关，抽签只是增加趣味，不决定结果。普通票在单个游戏上默认最多累计 6 分，避免人数多时外围意见压过核心成员。

### ⭐ 口碑分

把小黑盒、Steam、IGN 三个来源的评分加权平均后折算，默认权重分别是 0.4、0.35、0.25。缺哪个来源就按剩余权重重新分配，所以只有单一评分的游戏不会被拉低。Steam 取全语言好评率，50% 记 0 分、100% 记 10 分。TGA 默认获奖加 2 分、提名加 0.5 分，每款游戏只计一次，获奖优先。

### 🕐 时间表

一天切成 48 个半小时刻度，值为开始时间。各自标记后会自动合并成连续区间（例如 19:00、19:30、20:00 显示为 19:00–20:30），并标出全员都有空的格子。默认只显示晚上，可以切换到全天。

### 🔒 身份与令牌

分享链接中的令牌决定票种，接口使用 `d` 和 `k` 指定日期与类型、`t` 传递链接令牌。领票后个人令牌通过请求头传递，浏览器按日期、类型和票种分别保存身份及草稿。昵称会过滤空格、标点、零宽字符，并对照 `api/sensitive_words.txt` 里的违禁词。

## 🧱 技术栈

- PHP：服务端逻辑，按功能拆成多个接口文件，共用 `api/lib.php` 里的业务函数
- MySQL：存放场次、投票、计分规则、游戏库和价格缓存，表结构在 `api/schema.php`
- 原生 JavaScript：前端交互，不依赖框架和构建工具
- CSS 自定义属性：深浅色主题通过变量切换，没有预处理器

## 🗂️ 项目结构

```text
dicevote/
├── api/              # 接口与业务逻辑，config.php 是部署配置
├── assets/           # 样式、脚本和游戏截图
├── views/            # 页面模板
├── index.php         # 入口，按路径分发到首页、后台或投票页
└── install.php       # 安装自检，建库建表后可删除
```

## 👨‍💻 本地开发

### 🧰 环境

- PHP：8.0 或更高版本，需启用 `pdo_mysql`
- MySQL：5.7 或更高版本

### 🚀 启动开发服务器

```bash
php -S 127.0.0.1:8000 index.php
```

打开 `http://127.0.0.1:8000/install.php` 完成初始化，然后访问 `http://127.0.0.1:8000/admin`。

### 🎮 修改游戏清单

全新安装时从 `api/games.php` 写入 15 款预设游戏。之后在 `/admin` 的「游戏库」里新增、编辑、排序、停用或启用游戏。截图最多两张，填 `/` 开头的站内路径或 HTTP(S) URL，不支持上传。场次保存候选 ID，新增或停用游戏不改变已发布的候选范围；名称、截图和评分等资料仍共用，修改评分会影响已有场次的计分。

### ⚖️ 调整计分

在 `/admin` →「计分规则」设置三档顺位分、普通票上限、划掉扣分、口碑满分、评分来源权重和 TGA 奖励。划掉填负数，填 0 不扣分。偏离默认值时可逐项或全部恢复默认，点击「保存规则」后生效。所有含游戏的场次（包括已停票场次）都会按新规则重新计算，不修改原始选票。默认值见 `api/bootstrap.php`，保存的设置存放在 `scoring` 表。

## 🔐 安全报告

如果发现安全问题，请不要公开披露细节。请优先参考仓库中的 [SECURITY.md](./SECURITY.md) 提交安全报告。

## 📄 许可证

本项目基于 [GPL-3.0](./LICENSE) 开源。

<div align="center">
  <sub>Built with ❤️ by Sunny</sub>
</div>
