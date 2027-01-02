<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace support;

use Illuminate\Database\Eloquent\Model as EloquentModel;

class Model extends EloquentModel
{
}

// 首次加载模型时确保数据库连接与 Eloquent 已初始化（不依赖 webman/database 插件）
Db::init();
