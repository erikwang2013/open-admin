# 开放管理后台 (open-admin)

![小安 — open-admin 项目宠物](public/img/pet.svg)

基于 **webman v2 + Flutter** 的全栈管理后台系统：认证与 RBAC 权限、18 层纵深防御、Prometheus 可观测、多端客户端（Flutter Web / HarmonyOS）。

> 项目宠物「**小安**」是一只盾形守卫机器人，守在中间件链的「防护」与「鉴权」两道关卡上。
> 素材 [`public/img/pet.svg`](public/img/pet.svg)：纯 SVG（无脚本、无外部依赖、支持深色底与 `prefers-reduced-motion`），同时用作站点图标。
>
> 设计图：[系统架构](docs/diagrams/architecture.svg) · [功能设计](docs/diagrams/features.svg) · [生命周期](docs/diagrams/lifecycle.svg)
>
> 项目官网：[中文](https://package.erik.xyz/open-admin/) · [English](https://package.erik.xyz/open-admin/en/) · [本地源码](site/index.html)（响应式静态站点，无后端依赖）

> [English](docs/translations/README.en.md) | [开源版与商业版](docs/EDITIONS.md) | [架构设计图](docs/ARCHITECTURE.md) | [设计文档](docs/DESIGN.md) | [安全架构](docs/SECURITY.md) | [API 参考](docs/API.md)

## 项目宠物 · 小安

![小安](public/img/pet.svg)

**小安**（Xiao An）是 open-admin 的项目宠物，取自「**安**全」与「管理后**台**」——一只盾形守卫机器人。

- **盾形身体** — 对应 18 层纵深防御；顶部天线常亮，代表服务常驻内存（webman/workerman）
- **面屏双瞳** — 会定时眨眼；它盯着每一次请求，也盯着中间件链
- **胸前校验徽章** — 对勾常亮，代表 `method.path` 权限校验通过

**它出现在哪里**

| 位置 | 形式 |
|------|------|
| 站点首页 `GET /` | 主形象 + 项目简介与入口导航（[`app/view/index/view.html`](app/view/index/view.html)） |
| 安装向导 `/install` | 三步向导的页头形象（`InstallController::layout()`） |
| 浏览器标签页 | 站点图标 `rel="icon" type="image/svg+xml"` |
| 本文档与设计图 | 项目头像 + 架构图右下角的宠物卡片 |

> 素材单一来源：[`public/img/pet.svg`](public/img/pet.svg)。修改它即同时更新以上全部位置。

**自己画一个？** 图标规范：主色 `#1677FF`、暖色天线 `#FA8C16`、校验绿 `#52C41A`；画布 `240 × 320`，盾形居中，最小可用尺寸 48 px。


## 项目宠物表情形态 · 小安

| 表情 | 预览 | 短码 |
|---|---|---|
| 笑 | ![笑](docs/pet-expressions/smile.svg) | `:emoji-smile:` |
| 欢乐 | ![欢乐](docs/pet-expressions/joy.svg) | `:emoji-joy:` |
| 哭 | ![哭](docs/pet-expressions/cry.svg) | `:emoji-cry:` |
| 沮丧 | ![沮丧](docs/pet-expressions/depressed.svg) | `:emoji-depressed:` |
| 惊恐 | ![惊恐](docs/pet-expressions/terrified.svg) | `:emoji-terrified:` |
| 愤怒 | ![愤怒](docs/pet-expressions/angry.svg) | `:emoji-angry:` |
| 撒娇 | ![撒娇](docs/pet-expressions/coquettish.svg) | `:emoji-coquettish:` |
| 卖萌 | ![卖萌](docs/pet-expressions/cute.svg) | `:emoji-cute:` |
| 讨好 | ![讨好](docs/pet-expressions/pleasing.svg) | `:emoji-pleasing:` |
| 敲打 | ![敲打](docs/pet-expressions/knocking.svg) | `:emoji-knocking:` |
| 捂脸 | ![捂脸](docs/pet-expressions/facepalm.svg) | `:emoji-facepalm:` |
| 吐舌头 | ![吐舌头](docs/pet-expressions/tongue.svg) | `:emoji-tongue:` |

> 12 种彩色动态形态：笑 / 欢乐 / 哭 / 沮丧 / 惊恐 / 愤怒 / 撒娇 / 卖萌 / 讨好 / 敲打 / 捂脸 / 吐舌头。每个 SVG 自带表情、情绪特效与整体动效，并遵循 `prefers-reduced-motion`。

## 视觉资产授权 / Visual Assets License

本项目的项目宠物、图片、图标、表情（包括 `docs/pet-expressions/` 等目录下的
SVG / PNG）**不是开源资产**，版权归作者所有。未经书面许可不得复制、修改、再分发或
用于商业用途；商业使用需取得商业授权，联系 **erik@erik.xyz**。详见
[ASSETS-LICENSE.md](ASSETS-LICENSE.md)。

> 代码部分采用 [MIT License](LICENSE) 开源；第三方素材（如明确标注的 Go Gopher 等）仍遵循其原许可证。

## 功能清单

| 业务域 | 功能 | 说明 |
|--------|------|------|
| 🔐 认证 | 登录/刷新令牌/登出 | 点击验证码（标记原子消费）+ JWT + 黑名单；密码长度合法时未知用户走占位 bcrypt；刷新轮换 60 秒宽限 + 并发锁（409）+ HarmonyOS 单飞 |
| | 账号锁定 | 5 次失败锁定 15 分钟（已存在用户按 userId、未知用户名按归一化名计数） |
| | 并发会话限制 | 同一用户最多 3 个有效 Token；改密/禁用/删除吊销全部会话 |
| 📊 仪表盘 | 实时统计/趋势图/分布图/最近操作 | Redis 缓存 5 分钟 |
| 👥 用户管理 | CRUD + 批量删除/启禁用 + 角色分配 | 软删除 + 密码二次确认（5 次/5 分钟节流）；不能删除自己或最后一名启用的超管；角色分配受权限子集与目标管理边界约束 |
| | Excel 批量导入（异步） | 202 + `job_id`，`import-worker` 串行消费队列，`/admin/import/status/{job}` 轮询；逐行校验 + 通用错误报告；5MB / 2000 行 / 32,000 单元格预检；Redis 导入锁（并发返回 409，Redis 故障失败关闭） |
| 🔒 角色权限 | 角色 CRUD + 权限树 + 角色分配 | RBAC method.path 粒度鉴权；`GET /admin/role/options` 仅返回可授予的启用角色；角色创建/更新/删除同样受权限子集边界约束（`RbacService::canGrantPermissions`），角色列表返回已选权限，禁止创建含 `*` 的权限且普通权限行中的 `*` 一律忽略；内置 `super_admin` 禁改删（通配 `*` 权限） |
| ⚙ 系统配置 | 键值对 CRUD | 分组管理 |
| 📋 操作审计 | 日志查询 + 来源端检测 | 8 平台自动识别；请求体 phone/email/id_card/mobile/address 递归脱敏；请求体超长按 UTF-8 截断至 60KB，避免 TEXT 列写入失败丢弃审计记录 |
| 📁 文件管理 | 上传/Excel 导出/PDF 导出 | 敏感数据自动脱敏；数据单元格显式字符串写入（防公式注入）；导出超过 5000 行、未知表/筛选字段或非标量数据返回 422；非法 hashid 与非法入参返回 422 而非 500 |
| 🛡 安全防护 | 18 层纵深防御 | XSS/SQL注入/路径遍历/命令注入/CSRF/限流/CSP（含静态站点独立 CSP）；安全中间件显式传入 Content-Type/长度/Host/Origin（webman 常驻进程无 $_SERVER 请求值）；验证码按 IP 30 次/分钟并关闭退化成全局限额的包内置限流；改密与二次确认共用 5 次/5 分钟节流；安装向导仅在无 `install.lock` 时注册；Redis 故障时 API/管理端 503 失败关闭 |
| 🏥 运维 | 健康检查/metrics/API 文档/security.txt | `/health` 在数据库或 Redis 不可用时返回 503；Prometheus 指标 `open_admin_active_users` / `open_admin_total_users` / `open_admin_db_up` / `open_admin_redis_up` / `open_admin_info`（版本来自 `config/app.php`，`APP_VERSION` 可覆盖）+ OpenAPI 3.0 + 轻量 `/apidoc/` 调试页 + Docker CI |
| 🌐 国际化 | 中英文切换 | Accept-Language 头 / ?lang= 参数 |

## 技术栈

| 层 | 技术 | 说明 |
|---|------|------|
| 后端框架 | webman v2 (workerman) | 超高性能 PHP 常驻进程框架 |
| PHP 版本 | 8.0–8.6 | 8.0 使用 webman 1.6 兼容线，8.1+ 使用 webman 2.x |
| 数据库 | MySQL 8.0+ | 表前缀 `erik_`，BIGINT 非自增主键 |
| 管理端前端 | Flutter 3.x | Web 端为 PC 管理后台风格（`apps/flutter/`） |
| 移动端 | HarmonyOS ArkTS | 鸿蒙原生客户端（`apps/harmonyos/`），支持手机/平板/2in1 |

## 核心依赖

| 包 | 用途 |
|---|------|
| `erikwang2013/snowflake-php` | Snowflake 算法生成全局唯一 BIGINT 主键 |
| `erikwang2013/hashids` | API 层 ID 加解密，隐藏真实数据库 ID |
| `erikwang2013/jwt-webman` | JWT 认证令牌签发与校验 |
| `erikwang2013/encryption` | 接口传输层敏感数据加解密 |
| `erikwang2013/encryptable` | 数据库存储层敏感字段自动加解密 |
| `erikwang2013/season` | 国家旗帜数据 |
| `erikwang2013/poster-php` | 点击验证码生成与校验 + 海报生成 |
| `phpoffice/phpspreadsheet` | Excel 导出（按 PHP 版本解析 2–5 兼容版本） |
| `dompdf/dompdf` | PDF 导出（^3.1.6，含安全公告修复） |
| `illuminate/database` 等 | ORM / 校验 / 翻译（Laravel 9–11，PHP 8.0–8.2 自动使用兼容版本） |

## 项目结构

```
open-admin/
├── app/
│   ├── admin/controller/       # 管理端控制器
│   │   ├── DashboardController.php # 仪表盘（Redis缓存）
│   │   ├── UserController.php      # 用户 CRUD + 批量操作
│   │   ├── RoleController.php      # 角色 CRUD
│   │   ├── PermissionController.php# 权限 CRUD
│   │   ├── ConfigController.php    # 系统配置 CRUD
│   │   ├── LogController.php       # 操作日志查询
│   │   ├── ProfileController.php   # 个人中心 + 登出
│   │   ├── ExportController.php    # Excel/PDF 导出
│   │   ├── ImportController.php    # Excel 导入用户（异步入队/状态查询）
│   │   ├── UploadController.php    # 文件上传
│   │   ├── HealthController.php    # 健康检查
│   │   ├── DocsController.php      # OpenAPI 文档
│   │   └── BaseController.php      # 基础控制器
│   ├── api/
│   │   └── v1/controller/          # API v1 控制器（版本体现在 URL 前缀 /api/v1）
│   │       ├── CaptchaController.php # 点击验证码
│   │       └── AuthController.php    # 登录/刷新令牌
│   ├── common/                 # 公共工具类
│   │   ├── HashidsService.php  # ID 编解码
│   │   ├── SnowflakeService.php# Snowflake ID 生成
│   │   ├── EncryptionService.php # 数据加解密 + 脱敏
│   │   ├── SessionService.php  # 会话吊销（黑名单/水位线/轮换缓存/权限缓存）
│   │   ├── RbacService.php     # RBAC 授权边界（可授予角色/权限/目标管理边界）
│   │   ├── JwtService.php      # JWT 实例统一入口
│   │   ├── Validator.php       # 参数校验（illuminate/validation，按 PHP 版本兼容 9–11）
│   │   ├── SecurityRedisStorage.php # 安全包黑名单 Redis 存储（复用 support/Redis）
│   │   └── ImportJobService.php# 导入锁/队列/任务元数据
│   ├── middleware/             # 中间件
│   │   ├── Cors.php            # 跨域
│   │   ├── SecurityFilter.php  # 攻击检测拦截（HTTP方法限制/XSS/SQL注入/路径遍历/命令注入/CSRF）
│   │   ├── RateLimit.php       # Redis 限流（滑动窗口 + 响应头）
│   │   ├── AdminAuth.php       # JWT 认证 + 黑名单 + 账号状态/改密水位（故障关闭）
│   │   ├── AdminPermission.php # RBAC 权限校验（Redis 版本化 60s 缓存）
│   │   └── OperationLog.php    # 操作日志自动记录（含来源端检测）
│   ├── model/                  # 数据模型
│   ├── view/index/view.html    # 站点首页模板（GET /，含项目宠物与入口导航）
│   ├── queue/                  # 队列任务
│   └── process/                # 进程 (Http, Monitor, LogCleanup, ImportWorker)
├── apps/
│   ├── flutter/                # Flutter Web 管理后台（PC 风格）
│   │   ├── lib/app/
│   │   │   ├── pages/          # 6 个完整页面（仪表盘/用户/角色/配置/日志/个人中心）
│   │   │   ├── services/       # ApiService（JWT 拦截器）+ AuthService（Token 持久化）
│   │   │   ├── layouts/        # 响应式管理后台布局（侧边栏+顶栏+内容区）
│   │   │   └── theme/          # Material 3 双主题
│   │   └── web/index.html      # Web 入口（标题/描述/站点图标）
│   └── harmonyos/              # HarmonyOS 原生客户端（Token 无感刷新）
├── config/                     # 配置文件（含中文注释）
│   ├── route.php               # 路由 + API 版本策略
│   ├── middleware.php          # 全局中间件注册
│   └── ...                     # 各组件配置
├── database/                   # 数据库脚本
│   ├── install.sql             # 全量安装脚本（含权限种子数据）
│   └── backup/                 # 备份与恢复脚本
├── docs/                       # 文档
│   ├── ARCHITECTURE.md         # 架构设计图（Mermaid）
│   ├── DESIGN.md               # 设计文档
│   ├── SECURITY.md             # 安全架构设计
│   ├── API.md                  # API 参考文档
│   ├── EDITIONS.md             # 开源版与商业版对比
│   ├── diagrams/               # 图表目录
│   │   ├── architecture.svg    # 系统架构设计图（SVG）
│   │   ├── features.svg        # 功能设计图（SVG）
│   │   ├── lifecycle.svg       # 生命周期图（SVG）
│   │   └── 01..12-*.md         # 分解图（Mermaid，中英双语）
│   └── translations/           # 英文文档（README.en / CLAUDE.en）
├── public/                     # 公共入口（Web 根目录）
│   ├── img/pet.svg             # 项目宠物「小安」（SVG，兼作站点图标）
│   └── favicon.ico             # 兼容旧浏览器的 .ico 兜底
├── site/                       # 响应式静态官网（HTML/CSS/JS + 本地资源）
├── deploy/                     # 单机生产编排（compose + 密钥生成 + Nginx/TLS）
├── resource/translations/      # 运行时语言包（zh_CN / en）
├── tests/                      # PHPUnit 测试
├── runtime/                    # 运行时文件
└── vendor/                     # Composer 依赖
```

## 架构设计与图表

三张图均为**纯手写 SVG**（无脚本、无外部字体依赖、可无限缩放），可直接在 GitHub / 浏览器中查看，也可插入 PPT 与文档：

| 图 | 内容 | 文件 |
|---|------|------|
| 系统架构设计 | 四层拓扑：客户端层 → 网关层 → webman 应用层（中间件链 / 控制器 / 公共服务）→ 存储层，右侧含安全与可观测性 | [`docs/diagrams/architecture.svg`](docs/diagrams/architecture.svg) |
| 功能设计 | 12 个功能域 → 控制器入口 → 关键能力，底部为中间件执行链与数据接口规范 | [`docs/diagrams/features.svg`](docs/diagrams/features.svg) |
| 生命周期 | 安装 → 启动 → 接入 → 防护 → 鉴权 → 处理 → 持久化 → 响应审计，含异常分支与令牌生命周期 | [`docs/diagrams/lifecycle.svg`](docs/diagrams/lifecycle.svg) |

![open-admin 系统架构设计图](docs/diagrams/architecture.svg)

![open-admin 功能设计图](docs/diagrams/features.svg)

![open-admin 生命周期图](docs/diagrams/lifecycle.svg)

> 需要可编辑的源码级图表时，见 [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) 与 [`docs/diagrams/`](docs/diagrams/)（Mermaid，可粘贴到 [Mermaid Live](https://mermaid.live/) 编辑）。

## 环境要求

- PHP >= 8.0（8.0–8.6 均支持；8.0 环境会按约束解析到 webman-framework 1.6 / Laravel 9 / Symfony 6.0 等 EOL 依赖，`composer.json` 关闭了 `audit.block-insecure` 以允许安装，生产环境建议使用 PHP 8.2+）
- Composer 2.x
- MySQL >= 8.0
- Flutter >= 3.41（仅前端开发需要）

## 快速开始

### 1. 安装依赖

```bash
composer install
```

### 2. 配置环境变量

复制并修改环境变量（可选，不配置则使用 `config/*.php` 中的默认值）:

```bash
cp .env.example .env
```

关键配置项：

| 环境变量 | 说明 | 默认值 |
|---------|------|--------|
| `JWT_SECRET_KEY` | JWT 签名密钥（`config/jwt.php` 读取） | `open-admin-jwt-secret-change-in-production` |
| `HASHIDS_SALT` | Hashids 盐值 | `open-admin-hashids-salt-2026` |
| `ENCRYPTION_KEY` | API 加密密钥 | 32 字节默认值 |
| `SNOWFLAKE_DATACENTER_ID` | 数据中心 ID (0-31) | `1` |
| `SNOWFLAKE_WORKER_ID` | 工作节点 ID (0-31) | `1` |

**生产环境务必修改所有密钥为随机字符串。**

### 3. 一键安装

启动服务后，浏览器访问安装向导完成数据库初始化和管理员创建：

```bash
php start.php start
```

默认监听 `http://0.0.0.0:8791`（端口可在 `config/process.php` 修改）。

浏览器打开 **`http://localhost:8791/install`**，按向导填入：

| 步骤 | 内容 |
|------|------|
| ① 数据库配置 | 主机地址、端口、数据库名、用户名、密码 |
| ② 管理员设置 | 由向导创建管理员账号，表单为空，请自行填写用户名和密码（系统无内置默认账号） |

点击「开始安装」后自动完成建表、播种权限数据、创建管理员账号，并写入 `.env` 数据库配置。

> 安装完成后生成 `runtime/install.lock` 锁定文件。仅删除该文件**不足以**重装：安装程序发现数据库中已有管理员时会拒绝再次初始化。重新安装需要先清空或恢复为不含管理员的数据库（全新库），再删除 `runtime/install.lock`。

### 4. 登录

访问 `http://localhost:8791`，使用安装时设置的管理员账号密码登录。

### 5. 启动前端（可选）

**Flutter 管理后台（Web 端）:**

```bash
cd apps/flutter
flutter pub get
flutter run -d chrome    # Web 端（PC 管理后台风格）
```

**HarmonyOS 客户端（手机端）:**

使用 DevEco Studio 打开 `apps/harmonyos/` 目录，连接真机或模拟器运行。

### 6. Docker Compose 快速开始（本地/单机试跑）

> **⚠ 仅限本地试跑**：`.env.docker` 中的数据库密码、JWT/加密密钥均为公开且故意无效的占位值，**禁止直接暴露到公网**。首次启动前请先替换为有效值；生产环境请使用 `deploy/`（按服务隔离环境变量并自动生成随机密钥）。

项目根目录的 `docker-compose.yml` 提供 4 个服务的快速开始编排：Nginx、PHP (webman app)、MySQL、Redis。

```bash
# 1. 配置 Docker 环境变量（DB_HOST=mysql、REDIS_HOST=redis 已指向 compose 服务）
cp .env.docker .env

# 2. 启动所有服务
docker compose up -d

# 3. 浏览器访问安装向导完成初始化（Nginx 转发到 app:8791）
# http://localhost/install
# 数据库主机填写 mysql，端口 3306，库名/用户名/密码见 .env

# 4. 访问
# http://localhost  (Nginx: 静态官网 + 反向代理 webman)
# http://localhost/api/v1/...  (API)
```

- `Dockerfile`: PHP 8.3（Alpine，`--build-arg PHP_VERSION=8.0` 可切换 8.0–8.6）+ OPcache + redis/zip/gd 扩展（GD 含 FreeType/JPEG）+ Composer
- `docker-compose.yml`: 4 个服务编排；app 仅在容器内网监听 8791，对外由 Nginx 暴露 80
- `.env.docker`: Docker 环境专用环境变量

> 生产环境请使用 `deploy/` 单机编排（nginx/app/init/mysql/redis/backup + 按服务隔离的环境变量 + 自动生成密钥 + TLS），见下文「部署」。


## 静态官网

`site/` 是本项目的响应式静态官网，中英文独立页面，内容涵盖项目介绍、功能矩阵、小安表情、架构图、安装与使用说明、版本日志、站内搜索、打赏与 404 页面。

- 纯静态 HTML/CSS/JS，无服务端渲染与数据库依赖。
- three.js、图片、样式与脚本均放在 `site/assets/`，不依赖外部 CDN；仅 Busuanzi 统计脚本异步加载。
- 本地预览：`python3 -m http.server 8800 --directory site`，浏览器打开 `http://localhost:8800/`。
- 在线站点：[中文](https://package.erik.xyz/open-admin/) / [English](https://package.erik.xyz/open-admin/en/)；本地请用上面的静态服务器预览。
- Nginx 参考配置将 `/open-admin/` 直接映射到根目录 `site/`。

## 数据库规范

- **表前缀**: `erik_`
- **主键**: 所有表主键均为 `id BIGINT UNSIGNED NOT NULL`，**禁用 AUTO_INCREMENT**
- **ID 生成**: 主键 ID 由应用层 `SnowflakeService::generate()` 生成，分布式唯一
- **必备字段**: 每张表必须包含 `id`, `created_at`, `updated_at`
- **软删除**: 需要软删除的表添加 `deleted_at DATETIME DEFAULT NULL`
- **敏感字段**: 手机号、邮箱、身份证号等使用 `encryptable` 插件自动加解密，数据库字段使用 `VARCHAR(500)` 存储密文

## API 文档

完整的 API 参考（统一响应格式、错误码、全部端点详情、认证流程、限流策略、中间件链路）见 **[docs/API.md](docs/API.md)**，要点如下：

- **统一响应格式**: `{ "code": 0, "message": "success", "data": {...} }`，`code=0` 表示成功
- **错误码**: `202` 异步导入已入队 / `400` 参数错误 / `401` 未登录（含账号已删除/禁用、Token 早于改密水位） / `403` 无权限（含角色授予与目标管理边界） / `404` 不存在 / `409` 并发冲突（刷新轮换或导入锁） / `422` 验证失败 / `429` 限流 / `500` 服务器错误 / `503` Redis 或数据库故障导致鉴权、限流、导入或会话吊销失败关闭
- **API 版本**: 版本号体现在 URL 前缀中（如 `/api/v1/...`），不使用请求头
- **认证**: `Authorization: Bearer {token}`；access_token 有效期 2 小时，refresh_token 14 天；刷新令牌轮换后保留 60 秒宽限；改密/禁用/删除会吊销该用户全部会话
- **在线调试**: `/apidoc/` 提供单文件同源调试界面，直接从 `GET /api/docs` 读取 OpenAPI 规范
- **ID 处理**: 请求/响应中的 ID 为 hashids 加密字符串，不暴露真实数据库 ID

## 前端说明

### Flutter 管理后台（PC 风格）

- **布局**: 侧边栏（可折叠 64px/240px）+ 顶栏 + 内容区，响应式三断点（手机/平板/桌面）
- **页面**: 登录、仪表盘、用户管理、角色权限、系统配置、操作日志、个人中心
- **状态管理**: GetX（`ApiService` 单例 + `AuthService` Token 持久化）
- **用户表单**: 编辑时先请求详情接口加载完整 phone/email 与 `role_ids`，避免回写列表脱敏值；角色多选来自 `/admin/role/options`
- **仪表盘**: 统计卡片、趋势折线图（fl_chart）、饼图、最近操作日志
- **导出**: Excel/PDF 导出，PDF 含不可移除版权信息
- **批量操作**: 多选批量删除、批量启用/禁用
- **主题**: Material 3 浅色/深色双主题

### HarmonyOS 移动端

- **页面**: 登录、仪表盘、用户列表/详情、个人中心
- **认证**: JWT Bearer + 401 自动无感刷新 Token，刷新失败自动重定向登录页
- **存储**: Token 通过 AppStorage 管理

## 开发规范

- 全局函数/类引用不加前置 `\`，统一使用 `use` 导入
- 所有 PHP 文件头部必须包含版权声明
- 所有配置文件必须包含中文注释说明
- 数据库主键必须由应用层 snowflake 生成，禁止自增
- API 层所有参数和响应中的 ID 必须通过 hashids 加解密
- AdminPermission 中间件使用 Redis 缓存用户权限（键为 `perm:<perm_version>:<id>`，TTL=60s），消除 N+1 查询瓶颈；启用状态的 `super_admin` 角色直接返回通配权限 `['*']`；角色/权限/用户-角色变更后由 `RbacService::invalidatePermissionCaches()` 递增 `perm_version` 整体失效
- 会话吊销统一走 `SessionService::revokeUser()`：写 `user_pwd_changed:<id>` 水位线、按剩余 TTL 拉黑 `user_tokens` / `user_refresh_tokens` ZSET 成员、清理 `user_refresh_rotations` 轮换缓存与权限缓存；改密、禁用、删除、批量删除/禁用均在**写库前**调用，吊销失败中止写库并返回 503
- 角色分配：`role_ids`（hashid 数组）只允许授予操作者自身权限子集内的角色；非超管不得分配 `super_admin`、不得操作持有更高权限角色的账号；禁用角色的权限同样参与边界判断
- 用户/个人中心写入前先解密并校验：`phone` ≤ 20、`email` ≤ 254、`real_name` ≤ 50
- Excel 导入为异步任务：校验后获取 Redis `import_users_lock`（`SET NX EX 1800`，忙时 409），文件以 `0600` 存入 `runtime/imports/` 并入队，返回 202 + `job_id`；单进程 `import-worker` 串行消费，`GET /admin/import/status/{job}` 仅创建者可轮询 `queued`/`processing`/`completed`/`failed`；Redis 故障时失败关闭（503/500），不降级执行导入；`role_ids` 与用户写入同事务
- Excel 导出数据单元格使用显式字符串类型防止公式注入；`conditions` 必须是数组且键属于导出列、值为标量，未知表/非法标题/非字符串列返回 422
- 密码哈希统一使用 `password_hash(..., PASSWORD_BCRYPT, ['cost' => 10])`，固定 cost 与登录占位哈希一致（不受 PHP 8.4+ 默认 cost 12 影响）
- 翻译键直接传 `trans('key')`，不带 `messages.` 前缀（Symfony 的 domain 是独立参数）
- PHP 8.0–8.6 兼容：避免 8.1+ 专属语法（`never` 返回类型、`readonly` 提升等）；`support/Db.php` 提供 Capsule 数据库入口，不依赖 `webman/database` 插件（其要求 PHP 8.1+）

## 部署

### 快速开始（4 个服务）

项目根目录 `docker-compose.yml` 编排 `nginx`、`app`、`mysql`、`redis`，适合本地或单机试跑：

```bash
cp .env.docker .env
docker compose up -d
```

> **⚠ 仅限本地试跑**：`.env.docker` 默认密码/密钥为公开且故意无效的占位值，使用前先替换，禁止直接暴露公网；生产环境请使用下方 `deploy/` 编排。

### 生产部署（单机 6 个服务）

生产编排位于 `deploy/`，单机运行 `nginx`、`app`、`init`（一次性初始化）、`mysql`、`redis`、`backup`（每日自动备份），不依赖全文检索引擎：

| 服务 | 说明 |
|------|------|
| `nginx` | 80/443，TLS 终止、静态官网、反向代理到 `app:8791`；日志写 stdout/stderr |
| `app` | webman PHP 8.0–8.6 应用（默认 8.3），容器内监听 8791，仅经 Nginx 暴露 |
| `init` | 一次性初始化：建表、创建管理员，完成后退出 |
| `mysql` | MySQL 8.0，数据持久化到宿主机目录；错误/慢日志写 stderr |
| `redis` | Redis 7，AOF 持久化到宿主机目录；容器 384M / `--maxmemory 256mb --maxmemory-policy noeviction` |
| `backup` | 最小权限用户每日备份数据库 + 上传文件到 `deploy/data/backups`，保留 30 天；清理 180 天前操作日志 |

```bash
cd deploy
./generate-secrets.sh          # 生成 master .env、各服务 env、密钥、自签名 TLS 证书与管理员密码
docker compose up -d --build
```

- **环境变量按服务隔离**：`deploy/env/{app,init,mysql,redis,backup}.env`（目录 `700`、文件 `600`）；master `deploy/.env` 仅保存 compose 插值所需的域名、端口与 `APP_UID`/`APP_GID`。应用容器拿不到 MySQL root 密码和初始化管理员密码。生成脚本会原位更新已知键并追加缺失键，保留自定义项。
- `generate-secrets.sh` 默认幂等，只补齐缺失值；同时生成 `deploy/secrets/rsa_public_key.pem`、管理员密码 `deploy/secrets/admin_password.txt`，RSA 私钥写入 `app.env` 的 `RSA_PRIVATE_KEY`。
- `--regenerate` 先归档旧的 `deploy/.env`、`deploy/env/` 与 `deploy/secrets/` 到 `deploy/secrets/archive/<时间戳>/`，默认只轮换 JWT/ENCRYPTION/RSA/Redis 等应用密钥，并保留 `HASHIDS_SALT`、`ENCRYPTABLE_KEY`、现有 TLS 证书（真实域名证书不会被覆盖）、`DB_PASSWORD`、`MYSQL_ROOT_PASSWORD` 与管理员密码，不会破坏已有数据库。轮换 Hashids 用 `--rotate-hashids`（旧链接中的 ID 将失效）；轮换字段加密密钥用 `--rotate-encryptable`（旧密钥自动加入 `ENCRYPTION_PREVIOUS_KEYS`，旧数据仍可读取；完成数据重加密后再移除旧密钥），轮换 TLS 用 `--rotate-tls`，轮换数据库密码用 `--rotate-db`（脚本会打印需手动执行的 `ALTER USER` 命令），重置管理员密码用 `--reset-admin`。
- **宿主机属主**：`app`/`init` 以 `${APP_UID:-1000}:${APP_GID:-1000}` 运行，脚本用 `id -u`/`id -g` 写入 master `.env`，保证 `deploy/data/{runtime,upload}` 对宿主机用户可写。
- **日志**：Nginx 与 MySQL 写 stdout/stderr，由 Docker 按 `10m × 3` 轮转，用 `docker compose logs -f app` 查看；宿主机持久化目录为 `deploy/data/{mysql,redis,runtime,upload,backups}`。
- **资源上限**：compose 为各服务设置 CPU/内存/pids 上限（app 1.0/512M/256、init 0.5/256M/128、mysql 1.5/768M/512、redis 0.5/384M/128、nginx 0.5/128M/128、backup 0.5/256M/128）。Redis 容器 384M 与 `--maxmemory 256mb --maxmemory-policy noeviction` 配套，预留 128M 给 AOF 重写/fork、客户端缓冲与内存碎片，两者必须同步修改（如 `--maxmemory 512mb` 对应容器 640M）。`noeviction` 防止黑名单、水位线、权限缓存等安全键在内存压力下被淘汰，写满时相关请求失败关闭并触发告警。
- TLS：默认按 `DOMAIN`（默认 `localhost`）生成自签名证书；真实域名证书直接替换 `deploy/secrets/tls/fullchain.pem` 与 `privkey.pem`，脚本不会覆盖已有证书（`--rotate-tls` 除外）。80 端口仅放行 `/.well-known/acme-challenge/`，其余 301 到 HTTPS；HSTS 默认关闭，配置真实域名证书后再启用。
- 自动备份：`backup` 使用最小权限用户 `backup_reader` 每天执行 `mysqldump --single-transaction --no-tablespaces`，并把 `deploy/data/upload` 打包为 tar.gz，写入 `deploy/data/backups` 并保留 30 天；同时清理 180 天前的操作日志（每轮最多 10000 行）。应用内不监听端口的 `log-cleanup` 进程（`count=1`）启动时先尽力清理一次、之后每日按每批 10000 行、最多 10 批（单轮 100000 行）清理，作为兜底；`import-worker` 进程（`count=1`）串行消费 Redis 导入队列，启动时恢复未完成任务并清理过期任务文件。
- 启动顺序：`nginx` 通过 `depends_on.app.condition: service_healthy` 等待应用 `/health` 健康检查通过后再启动，避免容器启动瞬间返回 502。
- 异地备份：备份默认留在数据库宿主机磁盘。宿主机 cron 调用 `deploy/offsite-sync.sh`（读取 `deploy/.env` 的 `OFFSITE_TARGET`，支持 rsync `user@host:/path/` 与 rclone `rclone:remote:path`）；未配置目标或备份目录为空时拒绝执行，并排除未写完的临时文件。cron 示例与执行前检查清单见 `deploy/README.md` 的「异地备份」。
- RSA 公钥：`GET /api/v1/auth/public-key` 返回当前公钥，Flutter 登录前动态获取、失败时回退内置公钥；`--regenerate` 换钥后需确认该端点可达，依赖内置回退的旧客户端需重新构建。

PHP 镜像通过 `Dockerfile` 构建，基础镜像 `php:${PHP_VERSION}-cli-alpine`（`ARG PHP_VERSION` 默认 8.3，可传 8.0–8.6），启用 OPcache 并安装 redis/zip/gd 扩展（GD 含 FreeType/JPEG）。依赖不锁定 `composer.lock`，按构建时的 PHP 版本解析兼容版本。

### CI/CD

GitHub Actions 持续集成流水线：`.github/workflows/ci.yml`

- PHP 语法检查 (`php -l`) + PHPUnit 单元测试，PHP 矩阵覆盖 8.0–8.6（各版本按自身约束解析依赖；含锁键、刷新轮换、进程配置、会话吊销、操作日志脱敏、用户掩码、导入体积守卫，以及 `RbacBoundaryTest`、`ConfirmThrottleTest`、`PdfExportLimitTest`、`ImportAsyncTest`、`InstallEnvTest`、`SecurityFilterMetaTest`；CI 的 PHP job 提供 MySQL 8.0 与 Redis 7 service、安装 `zip` 扩展并将 `DB_PASSWORD` 设为 `root`，依赖服务用例实际执行；本地环境不可用时自动跳过）
- Flutter 静态分析 (`flutter analyze`)
- Docker 镜像构建 + PHP 扩展检查（redis/zip/gd、GD FreeType/JPEG）+ 根目录与 `deploy/` Compose 配置校验 + 两份 Nginx 配置 `nginx -t`

### 数据库备份

生产编排的 `backup` 服务每日自动备份数据库与上传文件到 `deploy/data/backups`（保留 30 天），并清理 180 天前的操作日志；应用内 `log-cleanup` 进程同样每日清理（单轮最多 10 批 × 10000 行）。异地副本由宿主机 cron 调用 `deploy/offsite-sync.sh`（读取 `OFFSITE_TARGET`）同步。下面两个脚本适用于宿主机直连数据库的场景。

`database/backup/` 目录：

- `backup.sh` — mysqldump + gzip 备份，自动清理 30 天前旧备份
- `restore.sh` — 交互式恢复，列出可用备份供选择

### Nginx 安全配置

生产部署请参考 `docs/nginx-security.conf` 配置反向代理安全加固。静态资源 location 会重复注入 `X-Content-Type-Options`、`X-Frame-Options`、`Referrer-Policy`、`Permissions-Policy` 与 `Cache-Control`（location 级 `add_header` 会覆盖继承值）；`/open-admin/`、`/open-admin/en/` 与 `/apidoc/` 各自注入独立 CSP（默认同源、允许内联脚本、官网额外放行 busuanzi、禁止 iframe 与跨源表单）。该配置与 `deploy/nginx/default.conf` 均在 CI 中执行 `nginx -t`。

## 开源不易，欢迎支持

| 微信 | 支付宝 |
|:---:|:---:|
| ![微信](./docs/weixinpay.png "微信") | ![支付宝](./docs/alipay.png "支付宝") |

## 开源版 vs 商业版

`open-admin` 是可直接运行的开源完整版：12 个功能域、18 层纵深防御、Flutter Web + HarmonyOS 客户端全部包含在开源版中，不拆分功能。商业版与开源版同源代码基线，面向商业交付提供授权、支持与定制；商业使用（含视觉资产）需取得书面授权。

| 维度 | 开源版（本仓库） | 商业版 |
|------|------------------|--------|
| 功能范围 | 12 功能域全量：认证、仪表盘、用户、角色权限、配置、审计、文件导入导出、上传、安全、运维、国际化与多端客户端 | 同源代码基线，无额外闭源模块；可按需定制 |
| 后端与客户端 | webman v2 + Flutter Web + HarmonyOS ArkTS | 同源 |
| PHP 版本 | 8.0–8.6（8.0 使用 webman 1.6 兼容线，生产建议 8.2+） | 8.0–8.6（同源） |
| 安全基线 | JWT + RBAC + 18 层纵深防御 + 操作审计 + 角色编辑权限边界 + 会话吊销失败关闭 | 同源 |
| 测试与 CI | 76 个 PHPUnit 测试 / 139 断言（本地 17 个 DB 用例跳过，CI MySQL 8.0 + Redis 7 全量执行）；PHP 8.0–8.6 矩阵 | 同源 |
| 授权 | 代码 MIT，视觉资产非商业授权（[ASSETS-LICENSE.md](ASSETS-LICENSE.md)）；仅限个人学习/研究与非商业使用 | 商业授权：含视觉资产商业使用、商业交付与技术支持、定制开发 |
| 支持 | GitHub Issues 社区支持 | 商业支持与交付，联系 **erik@erik.xyz** |
| 适用场景 | 个人学习、开源项目、内部系统原型 | 商业部署、需要视觉资产商用授权、定制开发与支持的团队 |

**商业版授权与交付条款请联系：erik@erik.xyz**

## 项目授权 / Project License

代码以 [MIT License](LICENSE) 开源。

Copyright (c) 2026 erik, erik@erik.xyz, https://erik.xyz

- 可自由使用、复制、修改、合并、发布、分发、再许可和销售本项目代码，需保留版权与许可声明。
- 视觉资产（项目宠物、图片、图标、表情等）不随代码的 MIT 许可开源，适用 [ASSETS-LICENSE.md](ASSETS-LICENSE.md)。
- 第三方组件仍遵循其各自原有的许可证。

**English:** The source code is released under the [MIT License](LICENSE). Visual assets are not covered by the MIT license and remain under [ASSETS-LICENSE.md](ASSETS-LICENSE.md). Third-party components retain their original licenses.
