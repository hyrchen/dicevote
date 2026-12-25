<?php
// 默认数据目录是站点目录下的 data/，一般不需要这个文件。
// 只有想把 SQLite 放到其他位置时，初始化网页会自动生成 api/config.local.php。
// 这个文件不进入 Git，上传新版本不会覆盖它。
return [
    'data_dir' => '/absolute/path/to/dicevote/data',
];
