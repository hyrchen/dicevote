<?php
// 初始化网页在需要自定义数据目录时会自动生成 api/config.local.php。
// 这个文件不进入 Git，上传新版本不会覆盖它。也可手动复制本文件后只填 data_dir。
return [
    'data_dir' => '/absolute/path/to/dicevote-data',
];
