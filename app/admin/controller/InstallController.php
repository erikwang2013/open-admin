<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace app\admin\controller;

use app\common\SnowflakeService;
use support\Log;
use support\Request;
use support\Response;

/**
 * 系统安装向导
 *
 * 首次部署时通过 Web 界面完成:
 *   1. 数据库连接配置
 *   2. 管理员账号密码设置
 *   3. 执行 database/migrations/open_admin.sql
 */
class InstallController
{
    /**
     * 已安装锁校验
     *
     * 注意: 不可在构造函数里 echo + exit —— webman 常驻进程下 exit 会直接终止当前
     * workerman 工作进程（客户端收到空响应，进程被反复重启），必须由 action 返回 Response 短路。
     */
    private function guardInstalled(): ?Response
    {
        if (!is_file(runtime_path('install.lock'))) {
            return null;
        }
        return response($this->layout('系统已安装', <<<HTML
            <div class="info">系统已安装完成。重新安装仅删除 <code>runtime/install.lock</code> 不够，还需清空数据库或从备份恢复到未安装状态，然后重新运行安装向导。</div>
            <div class="actions"><a href="/" style="display:inline-block;padding:10px 36px;background:#1890ff;color:#fff;border-radius:6px;text-decoration:none;font-size:15px">返回首页</a></div>
            HTML), 403);
    }

    /**
     * 步骤 1: 数据库配置表单
     */
    public function index(Request $request): Response
    {
        if ($guard = $this->guardInstalled()) return $guard;
        return response($this->renderStep1());
    }

    /**
     * 步骤 2: 验证数据库 → 管理员设置
     */
    public function step2(Request $request): Response
    {
        if ($guard = $this->guardInstalled()) return $guard;
        $db = $request->post();
        $errors = $this->validateDb($db);
        if ($errors) {
            return response($this->renderStep1(implode("\n", $errors)));
        }
        $connError = $this->testConnection($db);
        if ($connError) {
            return response($this->renderStep1($connError));
        }
        return response($this->renderStep2($db));
    }

    /**
     * 执行安装
     */
    public function install(Request $request): Response
    {
        if ($guard = $this->guardInstalled()) return $guard;
        $data = $request->post();
        $db = $data['db'] ?? [];
        $admin = $data['admin'] ?? [];
        if (!is_array($db)) $db = [];
        if (!is_array($admin)) $admin = [];

        $dbErrors = $this->validateDb($db);
        if ($dbErrors) {
            return response($this->renderStep1(implode("\n", $dbErrors)));
        }
        $adminErrors = $this->validateAdmin($admin);
        if ($adminErrors) {
            return response($this->renderStep2($db, implode("\n", $adminErrors)));
        }

        try {
            $pdo = $this->getPdo($db);

            // 判断目标库状态，避免 DROP TABLE 覆盖已有数据
            $schemaReady = false;
            if ($pdo->query("SHOW TABLES LIKE 'erik\\_admin\\_user'")->fetchColumn()) {
                if ((int) $pdo->query('SELECT COUNT(*) FROM erik_admin_user')->fetchColumn() > 0) {
                    return response($this->renderStep2($db, '系统已安装'));
                }
                // 表已存在但为空：Docker 入口已执行过 install.sql，只补建管理员
                $schemaReady = true;
            } else {
                $otherTables = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'erik\\_%'")->fetchColumn();
                if ($otherTables > 0) {
                    return response($this->renderStep2($db, '数据库非空（存在 erik_ 表但缺少用户表），已拒绝安装以避免覆盖数据'));
                }
            }

            if (!$schemaReady) {
                $sqlFile = base_path() . '/database/install.sql';
                $sql = file_get_contents($sqlFile);
                $pdo->exec($sql);
            }

            // 创建首个管理员并绑定超级管理员角色（事务保证不留无角色管理员）
            $pdo->beginTransaction();
            try {
                $userId = SnowflakeService::generate();
                $stmt = $pdo->prepare('INSERT INTO `erik_admin_user` (`id`, `username`, `password`, `real_name`, `status`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, 1, NOW(), NOW())');
                $stmt->execute([
                    $userId,
                    $admin['username'],
                    password_hash($admin['password'], PASSWORD_BCRYPT, ['cost' => 10]),
                    $admin['real_name'] ?? '系统管理员',
                ]);

                $pdo->prepare('INSERT INTO `erik_admin_user_role` (`user_id`, `role_id`) VALUES (?, ?)')
                    ->execute([$userId, '10000000000000001']);

                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }

            $this->writeEnv($db);
            file_put_contents(runtime_path('install.lock'), date('Y-m-d H:i:s'));

            return response($this->renderSuccess($admin));
        } catch (\Throwable $e) {
            // 异常细节只写服务端日志，页面只显示通用提示
            Log::error('install failed: ' . $e->getMessage());
            return response($this->renderStep2($db, '安装失败，请检查数据库配置后重试'));
        }
    }

    private function validateDb(array $db): array
    {
        $errors = [];
        foreach (['host' => '数据库主机', 'port' => '端口', 'database' => '数据库名', 'username' => '用户名'] as $k => $label) {
            if (!isset($db[$k]) || !is_scalar($db[$k]) || trim((string) $db[$k]) === '') {
                $errors[] = "{$label} 不能为空";
            }
        }
        if (isset($db['password']) && !is_scalar($db['password'])) {
            $errors[] = '数据库密码格式不正确';
        }
        return $errors;
    }

    private function validateAdmin(array $admin): array
    {
        $errors = [];
        if (!isset($admin['username']) || !is_string($admin['username']) || strlen($admin['username']) < 3) $errors[] = '用户名至少 3 个字符';
        if (!isset($admin['password']) || !is_string($admin['password']) || strlen($admin['password']) < 6) $errors[] = '密码至少 6 个字符';
        if (($admin['password'] ?? '') !== ($admin['password_confirm'] ?? '')) $errors[] = '两次密码不一致';
        return $errors;
    }

    private function testConnection(array $db): string
    {
        try { $this->getPdo($db)->query('SELECT 1'); return ''; }
        catch (\Throwable $e) {
            Log::error('install db test failed: ' . $e->getMessage());
            return '数据库连接失败，请检查主机、端口、库名与账号密码';
        }
    }

    private function getPdo(array $db): \PDO
    {
        $dsn = "mysql:host={$db['host']};port={$db['port']};dbname={$db['database']};charset=utf8mb4";
        return new \PDO($dsn, $db['username'], $db['password'] ?? '', [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
    }

    private function writeEnv(array $db): void
    {
        $envFile = base_path() . '/.env';
        $env = is_file($envFile) ? file_get_contents($envFile) : '';
        foreach ([
            'DB_HOST'     => $db['host'],
            'DB_PORT'     => $db['port'],
            'DB_DATABASE' => $db['database'],
            'DB_USERNAME' => $db['username'],
            'DB_PASSWORD' => $db['password'] ?? '',
        ] as $key => $val) {
            $env = self::replaceEnvValue($env, $key, (string) $val);
        }

        // 缺失或为空时补充随机 hashids 盐值，避免空盐部署
        foreach (['HASHIDS_SALT', 'HASHIDS_ALT_SALT'] as $key) {
            if (preg_match("/^{$key}=\S/m", $env)) {
                continue;
            }
            $env = self::replaceEnvValue($env, $key, bin2hex(random_bytes(16)));
        }

        file_put_contents($envFile, $env);
    }

    /**
     * 写入 .env 的单个键值：值按字面量写入（preg_replace 回调不解释 $ 反向引用），
     * 并移除换行防止注入额外的配置行
     */
    public static function replaceEnvValue(string $env, string $key, string $value): string
    {
        $value = str_replace(["\r", "\n"], '', $value);
        $line  = $key . '=' . $value;
        $pattern = '/^' . preg_quote($key, '/') . '=.*/m';
        if (preg_match($pattern, $env)) {
            return preg_replace_callback($pattern, static fn () => $line, $env);
        }
        return $env . "\n" . $line;
    }

    // ============================================================
    // 视图
    // ============================================================

    private function renderStep1(string $error = ''): string
    {
        return $this->layout('步骤 1/3 · 数据库配置', <<<HTML
            {$this->alert($error, 'error')}
            <form method="post" action="/install/step2">
                <div class="field"><label>数据库主机</label><input name="host" value="127.0.0.1" required></div>
                <div class="field"><label>端口</label><input name="port" value="3306" required></div>
                <div class="field"><label>数据库名</label><input name="database" value="open_admin" required></div>
                <div class="field"><label>用户名</label><input name="username" value="root" required></div>
                <div class="field"><label>密码</label><div class="pwd-wrap"><input name="password" type="password"><span class="eye" onclick="togglePwd(this)">👁</span></div></div>
                <div class="actions"><button type="submit">测试连接 → 下一步</button></div>
            </form>
        HTML);
    }

    private function renderStep2(array $db, string $error = ''): string
    {
        $info = "{$db['username']}@{$db['host']}:{$db['port']}/{$db['database']}";
        $hidden = '';
        foreach ($db as $k => $v) {
            $hidden .= '<input type="hidden" name="db[' . $this->e((string) $k) . ']" value="' . $this->e((string) $v) . '">';
        }
        return $this->layout('步骤 2/3 · 管理员账号', <<<HTML
            <div class="info">数据库连接成功: <code>{$this->e($info)}</code></div>
            {$this->alert($error, 'error')}
            <form method="post" action="/install/install">
                {$hidden}
                <div class="field"><label>管理员用户名</label><input name="admin[username]" required></div>
                <div class="field"><label>管理员密码</label><div class="pwd-wrap"><input name="admin[password]" type="password" required><span class="eye" onclick="togglePwd(this)">👁</span></div></div>
                <div class="field"><label>确认密码</label><div class="pwd-wrap"><input name="admin[password_confirm]" type="password" required><span class="eye" onclick="togglePwd(this)">👁</span></div></div>
                <div class="field"><label>姓名</label><input name="admin[real_name]" value="系统管理员"></div>
                <div class="actions"><button type="submit">开始安装</button></div>
            </form>
        HTML);
    }

    private function renderSuccess(array $admin): string
    {
        return $this->layout('安装完成', <<<HTML
            <div style="text-align:center">
                <h2 style="color:#52c41a;margin-bottom:16px">安装成功</h2>
                <p>管理员账号: <strong>{$this->e($admin['username'])}</strong></p>
                <p>管理员密码已按你输入的内容设置，请妥善保管。</p>
                <hr>
                <a href="/" style="display:inline-block;padding:10px 32px;background:#1890ff;color:#fff;border-radius:6px;text-decoration:none;font-size:15px">进入系统</a>
                <p style="margin-top:12px;font-size:12px;color:#999">安装完成，请勿删除 <code>runtime/install.lock</code>。</p>
            </div>
        HTML);
    }

    private function alert(string $msg, string $type): string
    {
        if (empty($msg)) return '';
        $color = $type === 'error' ? '#cf1322' : '#0050b3';
        $bg   = $type === 'error' ? '#fff2f0' : '#e6f7ff';
        $border = $type === 'error' ? '#ffccc7' : '#91d5ff';
        return "<div style='background:{$bg};border:1px solid {$border};color:{$color};padding:12px;border-radius:6px;margin-bottom:16px;font-size:13px'>" . nl2br($this->e($msg)) . "</div>";
    }

    /**
     * HTML 转义
     */
    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private function layout(string $title, string $body): string
    {
        return <<<HTML
        <!DOCTYPE html>
        <html lang="zh-CN">
        <head>
            <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
            <title>{$this->e($title)} — 开放管理后台</title>
            <link rel="icon" type="image/svg+xml" href="/img/pet.svg">
            <style>
                *{margin:0;padding:0;box-sizing:border-box}
                body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f0f2f5;color:#333;min-height:100vh;display:flex;align-items:center;justify-content:center}
                .box{background:#fff;border-radius:8px;box-shadow:0 2px 12px rgba(0,0,0,.08);width:460px;max-width:95vw;padding:36px 40px}
                .pet{display:block;width:76px;height:101px;margin:0 auto 10px}
                h1{font-size:22px;text-align:center;margin-bottom:6px;color:#1a1a2e}
                .sub{text-align:center;color:#999;font-size:13px;margin-bottom:20px}
                .field{margin-bottom:16px}
                .field label{display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#555}
                .field input{width:100%;padding:10px 12px;border:1px solid #d9d9d9;border-radius:6px;font-size:14px;transition:border-color .2s}
                .field input:focus{outline:none;border-color:#1890ff;box-shadow:0 0 0 2px rgba(24,144,255,.1)}
                .actions{margin-top:24px;text-align:center}
                .actions button{padding:10px 36px;background:#1890ff;color:#fff;border:none;border-radius:6px;font-size:15px;cursor:pointer}
                .actions button:hover{background:#40a9ff}
                .info{background:#e6f7ff;border:1px solid #91d5ff;color:#0050b3;padding:12px;border-radius:6px;margin-bottom:16px;font-size:13px;word-break:break-all}
                hr{border:none;border-top:1px solid #f0f0f0;margin:16px 0}
                .pwd-wrap{position:relative}.pwd-wrap input{padding-right:40px}
                .eye{position:absolute;right:10px;top:50%;transform:translateY(-50%);cursor:pointer;font-size:18px;user-select:none;opacity:.5;transition:opacity .2s}
                .eye:hover{opacity:1}.eye.show{opacity:1}
            </style>
        </head>
        <body>
            <div class="box">
                <img class="pet" src="/img/pet.svg" alt="小安 — open-admin 项目宠物" width="76" height="101">
                <h1>开放管理后台</h1>
                <div class="sub">安装向导 · {$this->e($title)}</div>
                {$body}
            </div>
            <script>function togglePwd(el){var inp=el.parentNode.querySelector('input');if(inp.type==='password'){inp.type='text';el.classList.add('show')}else{inp.type='password';el.classList.remove('show')}}</script>
        </body>
        </html>
        HTML;
    }
}
