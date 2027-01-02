# 架构设计图与业务逻辑图

> Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz

> 以下 Mermaid 图表在 GitHub / GitLab / VS Code 中可自动渲染。其他环境请使用 [Mermaid Live Editor](https://mermaid.live/) 查看。
>
> 需要无需渲染器的静态图（SVG）见 [第 14 节](#14-静态设计图svg)。

---

## 1. 系统拓扑架构

```mermaid
flowchart TB
    subgraph "客户端层"
        A1["Flutter Web<br/>PC 管理后台<br/>(Port 3000)"]
        A2["HarmonyOS ArkTS<br/>手机/平板客户端"]
    end

    subgraph "网关/边缘层 (Nginx Edge)"
        B1["Nginx Edge Node<br/>Docker nginx:alpine<br/>反向代理 + HTTPS + Gzip<br/>静态文件服务"]
    end

    subgraph "应用层 (webman v2)"
        C1["AdminAuth 中间件<br/>JWT 验证"]
        C2["AdminPermission 中间件<br/>RBAC 权限校验"]
        C3["管理端 Controller<br/>Dashboard / User / Role / Permission"]
        C4["/api/v1 路由组直连公开 Controller<br/>Captcha / Auth"]
        C5["Common Services<br/>Hashids / Snowflake / Encryption"]
    end

    subgraph "存储层"
        D1[("MySQL 8.0<br/>主存储<br/>表前缀 erik_")]
        D3[("Redis<br/>Session / 缓存<br/>Captcha 存储")]
    end

    subgraph "外部"
        E1["DevEco Studio<br/>HarmonyOS 构建"]
        E2["Flutter SDK<br/>Web 构建"]
    end

    A1 -->|"HTTPS / JSON<br/>JWT Bearer"| B1
    A2 -->|"HTTPS / JSON<br/>JWT Bearer"| B1
    B1 --> C1
    B1 --> C4
    C1 --> C2
    C2 --> C3
    C3 --> C5
    C4 --> C5
    C3 --> D1
    C4 --> D1
    C1 --> D3

    style A1 fill:#1677FF,color:#fff
    style A2 fill:#1677FF,color:#fff
    style B1 fill:#722ED1,color:#fff
    style C1 fill:#FA8C16,color:#fff
    style C2 fill:#FA8C16,color:#fff
    style C3 fill:#52C41A,color:#fff
    style C4 fill:#52C41A,color:#fff
    style C5 fill:#52C41A,color:#fff
    style D1 fill:#1890FF,color:#fff
    style D3 fill:#1890FF,color:#fff
```

---

## 2. 后端分层架构

```mermaid
flowchart TD
    subgraph "路由层 Route Layer"
        R1["config/route.php<br/>URL → Controller 映射"]
    end

    subgraph "中间件层 Middleware Layer"
        M_RL["RateLimit<br/>Redis 滑动窗口限流<br/>X-RateLimit 响应头"]
        M_SF["SecurityFilter<br/>攻击检测拦截<br/>XSS/SQL注入/路径遍历/CSRF"]
        M1["AdminAuth<br/>JWT Token 校验<br/>账号状态 + 改密水位<br/>注入 adminId"]
        M2["AdminPermission<br/>RBAC 鉴权<br/>method.path 匹配<br/>Redis 版本化权限缓存 60s"]
    end

    subgraph "控制器层 Controller Layer"
        CT1["BaseController<br/>success/fail<br/>encodeId/decodeId<br/>generateId<br/>confirmPassword"]
        CT2["UserController<br/>CRUD + 搜索 + 分页"]
        CT3["RoleController<br/>CRUD + 权限同步"]
        CT4["PermissionController<br/>CRUD + 树构建"]
        CT5["DashboardController<br/>统计/趋势/分布"]
        CT6["ExportController<br/>Excel/PDF 导出"]
        CT7["CaptchaController<br/>验证码生成/校验"]
        CT8["AuthController<br/>登录/刷新"]
    end

    subgraph "服务层 Service Layer"
        S1["HashidsService<br/>ID 编解码"]
        S2["SnowflakeService<br/>全局唯一 ID 生成"]
        S3["EncryptionService<br/>加解密 + 脱敏"]
        S4["SessionService<br/>会话吊销<br/>黑名单/水位线/缓存清理"]
        S5["RbacService<br/>授权边界<br/>可授予角色/目标管理"]
        S6["ImportJobService<br/>导入锁/队列/任务元数据"]
        S7["JwtService / Validator / SecurityRedisStorage<br/>JWT 单例 / illuminate 校验 / 安全黑名单存储"]
    end

    subgraph "后台进程 Background Processes"
        P1["ImportWorker<br/>串行消费导入队列<br/>恢复未完成任务"]
        P2["LogCleanup<br/>180 天日志清理"]
    end

    subgraph "模型层 Model Layer"
        MD1["AdminUser<br/>encryptable casts"]
        MD2["AdminRole"]
        MD3["AdminPermission"]
        MD4["OperationLog"]
        MD5["SystemConfig"]
    end

    subgraph "驱动层 Driver Layer"
        D1["MySQL PDO"]
        D3["Redis"]
    end

    R1 --> M_SF --> M_RL
    M_RL --> M1
    M_RL --> CT7 & CT8
    M1 --> M2
    M2 --> CT2 & CT3 & CT4 & CT5 & CT6
    CT1 -.->|extends| CT2 & CT3 & CT4 & CT5 & CT6
    CT2 & CT3 & CT4 & CT5 & CT6 & CT7 & CT8 --> S1 & S2 & S3
    CT2 & CT3 & CT6 --> S4 & S5
    CT2 & CT3 & CT4 & CT5 & CT6 & CT7 & CT8 --> MD1 & MD2 & MD3 & MD4 & MD5
    MD1 & MD2 & MD3 & MD4 & MD5 --> D1
    CT7 --> D3
    S4 --> D3
    S6 --> D3
    P1 --> S6 & D1
    P2 --> D1

    style R1 fill:#722ED1,color:#fff
    style M_SF fill:#FF4D4F,color:#fff
    style M_RL fill:#EB2F96,color:#fff
    style M1 fill:#FA8C16,color:#fff
    style M2 fill:#FA8C16,color:#fff
    style CT1 fill:#1677FF,color:#fff
```

---

## 3. 请求生命周期

```mermaid
sequenceDiagram
    participant C as 客户端
    participant N as Nginx
    participant MW_LOC as Locale
    participant MW_SF as SecurityFilter
    participant MW_RL as RateLimit
    participant MW1 as AdminAuth
    participant MW2 as AdminPermission
    participant CTL as Controller
    participant SVC as Service
    participant MDL as Model
    participant DB as MySQL
    participant OPLOG as OperationLog

    C->>N: HTTPS 请求 /admin 接口<br/>Header: Accept-Language: zh_CN
    N->>MW_LOC: 转发

    MW_LOC->>MW_LOC: locale = zh_CN (Accept-Language / ?lang=)
    MW_LOC->>MW_SF: 通过

    alt 非标准 HTTP 方法 (TRACE/CONNECT/PATCH...)
        MW_SF-->>C: 405 Method Not Allowed
    else 方法合法 (GET/POST/PUT/DELETE/OPTIONS/HEAD)
        Note over MW_SF: 方法白名单检查通过
    end

    alt 攻击检测触发
        MW_SF-->>C: 403 Forbidden
    end

    MW_SF->>MW_RL: 通过

    alt 限流触发
        MW_RL-->>C: 429 + Retry-After
    end

    MW_RL->>MW1: 通过

    alt Token 缺失或无效
        MW1-->>C: 401 Unauthorized
    else Token 有效
        MW1->>MW1: jwt()->verify(token)
        MW1->>MW2: $request->adminId = sub
    end

    alt 无权限
        MW2-->>C: 403 Forbidden
    else 有权限
        MW2->>CTL: 进入控制器
    end

    CTL->>CTL: 参数验证 (validator)
    CTL->>CTL: decodeId(hashid) → BIGINT

    alt 敏感操作 (DELETE)
        CTL->>CTL: confirmPassword(adminId, password)
        alt 密码错误
            CTL-->>C: 422 密码验证失败
        end
    end

    CTL->>MDL: AdminUser::find(id)
    MDL->>MDL: encryptable cast 自动解密
    MDL->>DB: SELECT
    DB-->>MDL: Row
    MDL-->>CTL: Model

    CTL->>SVC: encodeId(id) → hashid
    SVC-->>CTL: hash string

    CTL->>CTL: 构建响应 JSON
    CTL-->>C: 200 { code: 0, data: {...} }
    CTL-->>OPLOG: 记录操作日志 (POST/PUT/DELETE)
```

---

## 4. 认证与验证码流程

```mermaid
sequenceDiagram
    participant U as 用户
    participant CL as 客户端
    participant SV as 服务端
    participant JWT as JWT Service
    participant CAP as Captcha Service

    Note over U,CAP: === 第一步: 获取验证码 ===
    CL->>SV: POST /api/v1/captcha/generate
    SV->>CAP: captcha_create('click')
    CAP->>CAP: 生成 300×200 背景图
    CAP->>CAP: 随机放置 N 个中文目标
    CAP->>CAP: 生成 key, 存储 targets
    CAP-->>SV: { key, image(PNG base64), targets }
    SV-->>CL: 200 { key, image, extra.targets }

    Note over U,CAP: === 第二步: 用户点击 ===
    CL->>CL: 渲染验证码图片
    CL->>CL: 提示 "请按顺序点击: 树 → 鸟 → 花"
    U->>CL: 依次点击图中文字位置
    CL->>CL: 收集 clicks: [{x,y}, {x,y}, {x,y}]

    Note over U,CAP: === 第三步: 校验验证码 ===
    CL->>SV: POST /api/v1/captcha/verify { key, type, clicks }
    SV->>CAP: captcha_verify(key, 'click', clicks)
    alt 验证码错误
        CAP-->>SV: false
        SV-->>CL: 422 验证码错误
    else 验证码正确
        CAP-->>SV: true
        SV->>SV: SET captcha_verified:{key} = 1<br/>TTL 300s
        SV-->>CL: 200 { valid: true }
    end

    Note over U,CAP: === 第四步: 登录 ===
    CL->>SV: POST /api/v1/auth/login { username, password, captcha_key }
    SV->>SV: 原子 DEL captcha_verified:{key}<br/>返回 1 才继续，否则 422
    SV->>SV: 解密密码 + 长度校验
    SV->>SV: password_verify(真实哈希 / 固定 cost-10 占位哈希)
    alt 凭证错误
        SV-->>CL: 401 用户名或密码错误
    else 凭证正确
        SV->>JWT: jwt()->create({sub, username})
        JWT-->>SV: access_token (2h)
        SV->>JWT: jwt()->refresh()
        JWT-->>SV: refresh_token (14d)
        SV-->>CL: 200 { access_token, refresh_token, user }
    end

    Note over U,CAP: === 后续请求 ===
    CL->>SV: GET /admin/dashboard<br/>Authorization: Bearer access_token
    SV->>JWT: jwt()->verify(token)
    JWT-->>SV: { sub, username }
    SV-->>CL: 200 { dashboard data }
```

刷新令牌：`POST /api/v1/auth/refresh` 每次成功刷新都轮换 access/refresh 令牌；旧 refresh_token 立即加入黑名单，同时以 `refresh_rotation:<md5(旧令牌)>` 缓存新令牌对 60 秒，宽限期内再次提交同一旧令牌返回同一对令牌。并发轮换由 `refresh_lock:<md5>`（`SET NX EX 5` + Lua 释放）串行化，未命中缓存的并发请求返回 409；缓存令牌被拉黑时删除缓存并返回 401。刷新前校验密码变更水位 `user_pwd_changed:<userId>`，令牌签发早于水位时返回 401。密码修改、禁用、删除、批量禁用/删除由 `SessionService::revokeUser()` 统一写入水位、按 `user_tokens` / `user_refresh_tokens` 拉黑访问与刷新令牌、清理 `user_refresh_rotations` 与版本化权限缓存；角色变化只清权限缓存。登出会拉黑缓存中的令牌，并按 `user_refresh_rotations:<userId>` 清理；HarmonyOS 客户端对并发 401 使用单飞刷新。

---

## 5. RBAC 权限模型

```mermaid
flowchart LR
    subgraph "用户 User"
        U1["admin<br/>(超级管理员)"]
        U2["editor<br/>(编辑)"]
        U3["viewer<br/>(只读)"]
    end

    subgraph "角色 Role"
        R1["super_admin<br/>权限标识: *"]
        R2["editor<br/>权限标识: get.*, post.*"]
        R3["viewer<br/>权限标识: get.*"]
    end

    subgraph "权限 Permission (树)"
        P1["dashboard<br/>type=1 菜单"]
        P2["user<br/>type=1 菜单"]
        P3["get.admin/user<br/>type=3 API"]
        P4["post.admin/user<br/>type=3 API"]
        P5["delete.admin/user<br/>type=3 API"]
        P6["export.excel<br/>type=2 按钮"]
    end

    U1 --> R1
    U2 --> R2
    U3 --> R3

    R1 -->|"* (全权限)"| P1 & P2 & P3 & P4 & P5 & P6
    R2 --> P1 & P2 & P3 & P4
    R3 --> P1 & P3

    P2 --> P3 & P4 & P5
    P1 --> P6

    style U1 fill:#1677FF,color:#fff
    style R1 fill:#FA8C16,color:#fff
    style P1 fill:#52C41A,color:#fff
```

```mermaid
flowchart TD
    subgraph "权限类型"
        T1["type=1 菜单<br/>控制侧边栏显示/隐藏"]
        T2["type=2 按钮<br/>控制页面操作按钮"]
        T3["type=3 API<br/>控制接口访问"]
    end

    subgraph "权限标识格式"
        F1["{method}.{path}<br/>例: get.admin/user<br/>例: post.admin/user<br/>例: delete.admin/role"]
    end

    subgraph "判定流程"
        J1["提取 Token → adminId"]
        J2["查找用户启用角色"]
        J3["收集权限 slug<br/>perm:&lt;version&gt;:&lt;id&gt; 缓存 60s"]
        J4["构造 method.path"]
        J5{"匹配?"}
        J6["放行"]
        J7["403 Forbidden"]

        J1 --> J2
        J2 --> J3
        J3 --> J4
        J4 --> J5
        J5 -->|"是 / 持有启用 super_admin（*）"| J6
        J5 -->|否| J7
    end

    style J6 fill:#52C41A,color:#fff
    style J7 fill:#FF4D4F,color:#fff
```

`super_admin` 的放行不是按 `slug` 通配符匹配，而是 `RbacService::permissionsOf()` 在用户持有**启用**的 `super_admin` 角色时返回 `['*']`，中间件直接放行。角色分配与用户管理另有边界：非超管所授角色（含禁用角色）的权限必须是自身权限子集，不能分配 `super_admin`；编辑/删除/批量操作的目标用户所持角色（含禁用）都必须可授予，否则 403。`GET /admin/role/options` 仅返回当前管理员可分配的启用角色。

---

## 6. ID 全生命周期

```mermaid
flowchart LR
    subgraph "1. 生成"
        G1["SnowflakeService<br/>::generate()"]
        G2["datacenter_id(5bit)<br/>+ worker_id(5bit)<br/>+ timestamp(41bit)<br/>+ sequence(12bit)"]
        G3["BIGINT(18)<br/>例: 1750123456789"]
        G1 --> G2 --> G3
    end

    subgraph "2. 存储"
        S1["MySQL erik_* 表<br/>id BIGINT UNSIGNED<br/>NOT NULL"]
        S2["敏感字段<br/>encryptable cast<br/>AES-128-ECB 加密"]
        G3 --> S1
        S1 --> S2
    end

    subgraph "3. 传输"
        T1["HashidsService<br/>::encode(bigint)"]
        T2["hashid 字符串<br/>例: aB3xK9mW2pQ7rT5v"]
        S1 --> T1
        T1 --> T2
    end

    subgraph "4. 反向解码"
        R1["HashidsService<br/>::decode(hashid)"]
        R2["BIGINT"]
        T2 --> R1 --> R2
    end

    style G1 fill:#1677FF,color:#fff
    style T1 fill:#52C41A,color:#fff
    style S2 fill:#FA8C16,color:#fff
```

---

## 7. 数据加密分层

```mermaid
flowchart TB
    subgraph "传输层加密 (encryption)"
        E1["客户端发送敏感数据"]
        E2["AES-256-CBC 加密"]
        E3["API 传输密文"]
        E4["服务端解密处理"]
        E1 --> E2 --> E3 --> E4
    end

    subgraph "存储层加密 (encryptable)"
        D1["Model $casts<br/>email => Encryptable::class<br/>phone => Encryptable::class<br/>id_card => Encryptable::class"]
        D2["写入: 自动加密"]
        D3["MySQL VARCHAR(500)<br/>存储密文"]
        D4["读取: 自动解密"]
        D1 --> D2 --> D3 --> D4
    end

    subgraph "展示层脱敏 (mask)"
        M1["phone: 138****1234"]
        M2["email: a***@example.com"]
        M3["id_card: ********"]
        D4 --> M1 & M2 & M3
    end

    E4 --> D1

    style E2 fill:#1677FF,color:#fff
    style D2 fill:#FA8C16,color:#fff
    style M1 fill:#52C41A,color:#fff
```

---

## 8. 数据库 ER 关系

```mermaid
erDiagram
    erik_admin_user {
        BIGINT id PK "Snowflake"
        VARCHAR username UK
        VARCHAR password "bcrypt"
        VARCHAR real_name
        VARCHAR avatar
        VARCHAR email "加密"
        VARCHAR phone "加密"
        VARCHAR id_card "加密"
        TINYINT status
        DATETIME last_login_at
        VARCHAR last_login_ip
        DATETIME created_at
        DATETIME updated_at
        DATETIME deleted_at "软删除"
    }

    erik_admin_role {
        BIGINT id PK "Snowflake"
        VARCHAR name
        VARCHAR slug UK
        VARCHAR description
        TINYINT status
        DATETIME created_at
        DATETIME updated_at
    }

    erik_admin_permission {
        BIGINT id PK "Snowflake"
        BIGINT parent_id FK "自引用"
        VARCHAR name
        VARCHAR slug
        TINYINT type "1菜单2按钮3API"
        VARCHAR icon
        VARCHAR path
        INT sort
        DATETIME created_at
        DATETIME updated_at
    }

    erik_admin_user_role {
        BIGINT user_id PK_FK
        BIGINT role_id PK_FK
    }

    erik_admin_role_permission {
        BIGINT role_id PK_FK
        BIGINT permission_id PK_FK
    }

    erik_operation_log {
        BIGINT id PK "Snowflake"
        BIGINT user_id FK
        VARCHAR action
        VARCHAR method
        VARCHAR path
        VARCHAR ip
        VARCHAR source "来源端"
        TEXT input "脱敏"
        DATETIME created_at
    }

    erik_system_config {
        BIGINT id PK "Snowflake"
        VARCHAR group
        VARCHAR key
        TEXT value
        VARCHAR type
        VARCHAR description
        DATETIME created_at
        DATETIME updated_at
    }

    erik_admin_user ||--o{ erik_admin_user_role : "user_id"
    erik_admin_role ||--o{ erik_admin_user_role : "role_id"
    erik_admin_role ||--o{ erik_admin_role_permission : "role_id"
    erik_admin_permission ||--o{ erik_admin_role_permission : "permission_id"
    erik_admin_user ||--o{ erik_operation_log : "user_id"
    erik_admin_permission ||--o{ erik_admin_permission : "parent_id"
```

---

## 9. 导出业务流程

```mermaid
sequenceDiagram
    participant C as 客户端
    participant CTL as ExportController
    participant DB as MySQL
    participant FS as 文件系统

    Note over C,FS: === Excel 导出 ===
    C->>CTL: POST /admin/export/excel<br/>{ table, columns, conditions }
    CTL->>CTL: 校验 conditions：对象、已知列、标量值<br/>否则 HTTP 422
    CTL->>DB: SELECT ... LIMIT 5001
    DB-->>CTL: 数据
    CTL->>CTL: 超过 5000 行 → 返回 HTTP 422
    CTL->>CTL: 解密敏感字段
    CTL->>CTL: 脱敏处理 (maskPhone/maskEmail)
    CTL->>CTL: PhpSpreadsheet 构建<br/>setValueExplicit TYPE_STRING 防公式注入<br/>表头蓝底白字 / 边框只写一次<br/>冻结首行 / 自动筛选
    CTL->>FS: 写入 runtime/tmp/export_*.xlsx
    CTL-->>C: 文件下载

    Note over C,FS: === PDF 导出 ===
    C->>CTL: POST /admin/export/pdf<br/>{ type, title, data }
    CTL->>CTL: buildPdfHtml()<br/>页头: 标题+版权+时间<br/>内容: 表格或卡片<br/>页脚: 不可移除版权
    CTL->>CTL: Dompdf 渲染 A4 横向
    CTL->>FS: 写入 runtime/tmp/export_*.pdf
    CTL-->>C: 文件下载
```

导出 5000 行 × 9 列在 128M 工作进程下实测约占 65MiB，已接近安全上限，不要同时提高行数与列数。

用户导入采用异步队列，接口只做校验与入队，实际解析/写库由单进程 `import-worker` 执行：

```mermaid
sequenceDiagram
    participant C as 客户端
    participant IC as ImportController
    participant R as Redis
    participant W as ImportWorker
    C->>IC: POST /admin/import/users (file, role_ids)
    IC->>IC: 校验文件/角色边界
    IC->>R: SET NX EX 1800 import_users_lock
    alt 锁已被占用
        IC-->>C: 409
    else Redis 不可用
        IC-->>C: 503
    else 获取成功
        IC->>IC: 文件存 runtime/imports (0600)
        IC->>R: 写任务元数据 + LPUSH import_queue
        IC-->>C: 202 {job_id, status: queued}
    end
    W->>R: RPOPLPUSH import_queue → import_processing
    W->>W: processImport 逐行校验 + 事务写库
    W->>R: 更新任务 completed/failed + result
    C->>IC: GET /admin/import/status/{job}
    IC->>R: 读取任务元数据（仅创建者）
    IC-->>C: queued/processing/completed/failed
```

worker 重启时按 processing 列表恢复未完成任务，`processing_at` 60 秒宽限期避免滚动重启重复消费，锁 TTL 1800 秒兜底释放；Redis 不可用时接口失败关闭（获取锁 503，任务写入/入队失败 500 并清理文件、元数据与锁），不降级执行导入。`.xlsx` 在加载前做 ZIP 解压预检（`xl/**.xml` 超过 8MB 或单元格超过 32,000 个返回 422）；`.xls`/`.xlsx` 都在 `IOFactory::load()` 前读取工作表元数据（`listWorksheetInfo`），任一工作表超过 2001 行或行 × 列超过 32,000 单元格立即返回 422；加载后再用 `getHighestDataRow()` 复核，文件上限 5MB、数据行上限 2000 行。每行独立校验（用户名 3-50、密码 6-32、姓名 ≤50、手机 ≤20、邮箱 ≤254、状态 0/1），失败行记录行号与通用原因，用户与角色关联同事务写入并按行回滚；bcrypt 哈希 2000 行属 CPU 密集操作，锁 TTL 按最坏耗时设置。

---

## 10. Flutter Web 组件树

```mermaid
flowchart TD
    APP["AdminApp (GetMaterialApp)"]
    APP --> LP["/login<br/>LoginPage"]
    APP --> DB["/dashboard<br/>AdminLayout"]

    LP --> LF["登录表单<br/>用户名/密码/验证码"]
    LF --> CAPTCHA["点击验证码组件<br/>GestureDetector + Stack<br/>Image.memory(base64)<br/>点击标记 Circle"]

    DB --> SIDEBAR["侧边栏 NavigationDrawer<br/>可折叠 64px / 240px<br/>仪表盘/用户/角色/配置/日志"]
    DB --> HEADER["顶栏 56px<br/>折叠按钮 + 用户菜单<br/>退出登录 AlertDialog"]
    DB --> CONTENT["内容区"]
    CONTENT --> DASH["DashboardPage<br/>统计卡片 GridView<br/>趋势折线图 LineChart<br/>分布饼图 PieChart<br/>最近操作 ListTile"]

    style APP fill:#1677FF,color:#fff
    style CAPTCHA fill:#FA8C16,color:#fff
    style SIDEBAR fill:#722ED1,color:#fff
    style DASH fill:#52C41A,color:#fff
```

---

## 11. HarmonyOS 页面路由

```mermaid
flowchart LR
    EA["EntryAbility<br/>启动"]
    EA -->|"无 Token"| LP["LoginPage<br/>登录页"]
    EA -->|"有 Token"| DP["DashboardPage<br/>仪表盘"]

    LP -->|"登录成功<br/>replaceUrl"| DP

    DP -->|"pushUrl"| ULP["UserListPage<br/>用户列表"]
    DP -->|"pushUrl"| PP["ProfilePage<br/>个人中心"]

    ULP -->|"pushUrl"| UDP["UserDetailPage<br/>用户详情/新增/编辑"]
    ULP -->|"router.back"| DP
    UDP -->|"router.back"| ULP

    PP -->|"退出登录<br/>replaceUrl"| LP
    PP -->|"router.back"| DP

    style LP fill:#1677FF,color:#fff
    style DP fill:#52C41A,color:#fff
    style ULP fill:#FA8C16,color:#fff
    style UDP fill:#FA8C16,color:#fff
    style PP fill:#722ED1,color:#fff
```

---

## 12. 安全纵深防御全景

```mermaid
flowchart TB
    subgraph "第1层: 人机验证"
        L1["点击验证码<br/>Click Captcha<br/>登录强制"]
    end

    subgraph "第2层: 操作确认"
        L2["密码二次确认<br/>confirmPassword()<br/>删除/配置等敏感操作<br/>5 次/300 秒节流"]
    end

    subgraph "第3层: 传输安全"
        L3["HTTPS<br/>JWT Bearer Token<br/>RSA-2048 登录密码<br/>AES 兼容回退"]
    end

    subgraph "第4层: 身份认证"
        L4["JWT HS256<br/>access_token 2h<br/>refresh_token 14d<br/>轮换 60s 宽限 + 会话吊销"]
    end

    subgraph "第5层: 权限鉴权"
        L5["RBAC method.path<br/>启用 super_admin → *<br/>授予/管理边界（含禁用角色）"]
    end

    subgraph "第6层: 数据保护"
        L6["接口 ID: Hashids 加密<br/>请求体: Encryption 加密<br/>存储层: Encryptable 加密<br/>导出: 脱敏 + TYPE_STRING 防公式注入"]
    end

    subgraph "第7层: 审计追溯"
        L7["OperationLog<br/>用户/IP/时间/来源端/参数<br/>手机号/邮箱/身份证等 PII 脱敏"]
    end

    L1 --> L2 --> L3 --> L4 --> L5 --> L6 --> L7

    style L1 fill:#1677FF,color:#fff
    style L2 fill:#1677FF,color:#fff
    style L3 fill:#FA8C16,color:#fff
    style L4 fill:#FA8C16,color:#fff
    style L5 fill:#52C41A,color:#fff
    style L6 fill:#722ED1,color:#fff
    style L7 fill:#FF4D4F,color:#fff
```

补充：`AdminAuth` 黑名单与 `RateLimit` 在 Redis 故障时对 `/api/`、`/admin/` 返回 503（失败关闭），`/health`、`/metrics` 等非 API 路径放行；登录验证码标记原子消费、未知用户执行占位 bcrypt 抹平时间差；改密/禁用/删除会吊销目标全部会话；删除/禁用/角色变更不能移除最后一名启用的超级管理员，非超管不能分配或操作超管，内置 `super_admin` 角色禁止编辑/删除。

---

## 13. 部署拓扑

```mermaid
flowchart TB
    subgraph "DNS / 域名"
        DNS["DOMAIN（默认 localhost）"]
    end

    subgraph "单机 Docker Compose（deploy/）"
        NGX["Nginx :80/:443<br/>TLS 终止 · 静态官网<br/>反向代理到 app:8791"]
        WM["webman app :8791<br/>仅容器内网监听<br/>import-worker 单进程消费导入队列"]
        INIT["init（一次性）<br/>建表 + 创建管理员<br/>完成后退出"]
        MYSQL["MySQL 8.0<br/>deploy/data/mysql"]
        REDIS["Redis 7 · AOF<br/>noeviction · deploy/data/redis"]
        BACKUP["backup（每日）<br/>mysqldump + upload tar<br/>保留 30 天 · 日志 180 天"]
    end

    subgraph "宿主机持久化"
        DATA["deploy/data/<br/>mysql · redis<br/>runtime · upload · backups"]
    end

    subgraph "监控"
        MON["GET /health<br/>GET /metrics（Prometheus）"]
    end

    DNS --> NGX
    NGX -->|"depends_on: service_healthy"| WM
    WM --> MYSQL
    WM --> REDIS
    INIT --> MYSQL
    BACKUP --> MYSQL
    MYSQL -.-> DATA
    REDIS -.-> DATA
    BACKUP -.-> DATA
    WM --> MON

    style NGX fill:#722ED1,color:#fff
    style WM fill:#1677FF,color:#fff
    style INIT fill:#52C41A,color:#fff
    style MYSQL fill:#1890FF,color:#fff
    style REDIS fill:#1890FF,color:#fff
    style BACKUP fill:#52C41A,color:#fff
    style DATA fill:#F6F8FC,color:#1677FF
```

> 环境变量按服务隔离在 `deploy/env/{app,init,mysql,redis,backup}.env`（`600`，目录 `700`），master `deploy/.env` 只保存 compose 插值；应用与 init 以宿主机 `APP_UID`/`APP_GID` 运行。`backup` 使用最小权限用户 `backup_reader`，备份数据库、上传文件并清理 180 天前的操作日志；应用内 `log-cleanup` 进程每日清理同一张表作为兜底（每批 10000 行、最多 10 批）。`nginx` 通过 `depends_on.app.condition: service_healthy` 等待应用 `/health` 通过后再启动，避免上线瞬间 502。各服务设置 CPU/内存/pids 上限（app 1.0/512M/256、init 0.5/256M/128、mysql 1.5/768M/512、redis 0.5/384M/128、nginx 0.5/128M/128、backup 0.5/256M/128）；Redis 容器 384M 与 `--maxmemory 256mb --maxmemory-policy noeviction` 配套，预留 128M 给 AOF 重写/fork 与内存碎片，`noeviction` 防止黑名单/水位线/权限缓存等安全键被淘汰。应用内另有 `import-worker`（`count=1`）串行消费 Redis 导入队列，启动时恢复未完成任务。异地备份由宿主机 cron 调用 `deploy/offsite-sync.sh`（读取 `OFFSITE_TARGET`）。Nginx/MySQL 日志写 stdout/stderr，由 Docker 按 `10m × 3` 轮转；HSTS 默认关闭，配置真实域名证书后再启用。

---

## 14. 静态设计图（SVG）

以下三张图为**手写 SVG**（无脚本、无外部依赖、可无限缩放），无需 Mermaid 渲染器即可查看，适合直接插入文档、PPT 与 README：

| 图 | 内容 | 文件 |
|---|------|------|
| 系统架构设计 | 四层拓扑：客户端层 → 网关层 → webman 应用层 → 存储层，含安全防护与可观测性 | [architecture.svg](diagrams/architecture.svg) |
| 功能设计 | 12 个功能域 → 控制器入口 → 关键能力，附中间件执行链与数据接口规范 | [features.svg](diagrams/features.svg) |
| 生命周期 | 安装 → 启动 → 接入 → 防护 → 鉴权 → 处理 → 持久化 → 响应审计，含异常分支与令牌生命周期 | [lifecycle.svg](diagrams/lifecycle.svg) |

> 项目宠物「小安」素材：[`public/img/pet.svg`](../public/img/pet.svg)（纯 SVG，同时用作站点首页、安装向导与浏览器图标）
