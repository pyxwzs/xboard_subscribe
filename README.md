# Xboard Subscribe Service

独立订阅导出服务：只提供客户端拉取订阅配置的接口。  
**不修改主站 Xboard 代码**；连接同一 MySQL（建议只读账号）；订阅伪装路径与主站一致。

## 功能

- 路由：`GET /{subscribe_path}/{token}`
- **`subscribe_path` 只读主库 `v2_settings.subscribe_path`**（与主站后台「订阅路径」完全一致，无 `/s`、无环境变量兜底）
- 库里未配置或路径不对 → 直接 404
- 支持 Clash / SingBox / Surge 等协议导出（逻辑自主站复制）

## 部署方式：虚拟主机 / 宝塔 / aaPanel（推荐你这种）

不需要 Docker，也不需要常驻 `artisan serve`。把站点文档根指到 `public/`，和普通 Laravel 一样。

### 1. 上传目录

把整个 `subscribe-service` 上传到服务器，例如：

```text
/www/wwwroot/subscribe.你的域名.com/
```

或放在主站旁：

```text
/www/wwwroot/xboard/subscribe-service/
```

### 2. 安装依赖（SSH）

```bash
cd /www/wwwroot/subscribe.你的域名.com   # 改成你的实际路径
cp .env.example .env
composer install --no-dev -o
php artisan key:generate
chmod -R 775 storage bootstrap/cache
```

编辑 `.env`：

```env
APP_URL=https://subscribe.你的域名.com
DB_HOST=127.0.0.1          # 与主站同一 MySQL
DB_DATABASE=主站数据库名
DB_USERNAME=xboard_subscribe_ro   # 建议只读账号；也可用主站账号
DB_PASSWORD=数据库密码
```

### 3. 新建站点（关键）

在宝塔 / aaPanel 新建网站：

| 项 | 值 |
|----|----|
| 域名 | 例如 `subscribe.你的域名.com`（或子路径见下方） |
| 根目录 | `.../subscribe-service/public`（必须是 `public`） |
| PHP | **8.2+**，开启 `pdo_mysql`、`json`、`mbstring`、`openssl` |

伪静态选 **laravel**，或手动：

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

### 4. 让订阅走这个站点（二选一）

**方案 A：专用子域名（最简单）**

用户订阅地址改成：

```text
https://subscribe.你的域名.com/{subscribe_path}/{token}
```

其中 `{subscribe_path}` = 主站后台「系统设置 → 订阅路径」的值（库表 `v2_settings.subscribe_path`），本服务不做任何默认路径。

主站后台的「订阅 URL」可改成该子域名，用户端复制订阅时会用新地址。

**方案 B：仍用主域名伪装路径，反代到订阅站点**

主站 Nginx 增加（`yourpath` 换成你后台实际订阅路径）：

```nginx
location ^~ /yourpath/ {
    proxy_pass https://subscribe.你的域名.com;
    proxy_set_header Host subscribe.你的域名.com;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header User-Agent $http_user_agent;
}
```

这样客户端仍访问 `https://主站/{subscribe_path}/token`，实际由独立服务处理。

### 5. 验证

```bash
# 先看当前生效的伪装路径（来自数据库）
curl https://subscribe.你的域名.com/_health
# {"ok":true,"subscribe_path":"你后台配置的值"}

curl https://subscribe.你的域名.com/
# 应返回伪装首页 HTML（Nimbus Edge）

# 把下面的 PATH 换成 _health 里返回的 subscribe_path
curl -A "clash" "https://subscribe.你的域名.com/PATH/某个用户token"
```

---

## 本地 / 开发快速开始

```bash
cd subscribe-service
cp .env.example .env
composer install
php artisan key:generate
php artisan serve --host=127.0.0.1 --port=7002
```

```bash
curl http://127.0.0.1:7002/_health   # 查看当前 subscribe_path
curl http://127.0.0.1:7002/
curl -A "clash" "http://127.0.0.1:7002/{subscribe_path}/你的token"
```

## 只读数据库账号（推荐）

在 MySQL 执行（按实际库名修改）：

```sql
CREATE USER 'xboard_subscribe_ro'@'%' IDENTIFIED BY '强密码';
GRANT SELECT ON xboard.v2_user TO 'xboard_subscribe_ro'@'%';
GRANT SELECT ON xboard.v2_server TO 'xboard_subscribe_ro'@'%';
GRANT SELECT ON xboard.v2_plan TO 'xboard_subscribe_ro'@'%';
GRANT SELECT ON xboard.v2_settings TO 'xboard_subscribe_ro'@'%';
GRANT SELECT ON xboard.v2_server_route TO 'xboard_subscribe_ro'@'%';
GRANT SELECT ON xboard.v2_server_group TO 'xboard_subscribe_ro'@'%';
FLUSH PRIVILEGES;
```

本服务的 `admin_setting()` / `Setting::save()` 已做成只读 no-op，即使连读写账号也不会通过本服务改配置。

## 反向代理（与主站分流）

主站继续处理面板业务；订阅路径转发到本服务（7002）：

```nginx
# yourpath = 后台「订阅路径」，与 v2_settings.subscribe_path 一致
location ^~ /yourpath/ {
    proxy_pass http://127.0.0.1:7002;
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header User-Agent $http_user_agent;
}
```

Caddy 示例：

```caddy
handle_path /yourpath/* {
    reverse_proxy 127.0.0.1:7002
}
```

> 主站后台修改「订阅路径」后：本服务会自动跟库（约 60 秒缓存）；**若用了 Nginx/Caddy 反代，location 也要改成新路径**。

## 与主站协议同步

本目录下的 `app/Protocols/`、`resources/rules/` 是从主站复制的。主站协议大改后，可手动同步：

```bash
# 在仓库根目录执行
cp app/Protocols/*.php subscribe-service/app/Protocols/
cp resources/rules/default.* subscribe-service/resources/rules/
```

或使用脚本：

```bash
bash subscribe-service/bin/sync-from-main.sh
```

## Docker（可选）

```bash
cd subscribe-service
docker build -t xboard-subscribe .
docker run -d --name xboard-subscribe -p 7002:8000 \
  --env-file .env xboard-subscribe
```

## 目录说明

| 路径 | 说明 |
|------|------|
| `app/Http/Controllers/SubscribeController.php` | 订阅导出入口 |
| `app/Http/Middleware/ClientToken.php` | token 鉴权 |
| `app/Protocols/` | 协议导出（自主体复制） |
| `app/Support/Setting.php` | 只读读取 v2_settings |
| `routes/web.php` | 动态伪装路径路由 |
| `.env` | 独立 DB 连接 |

## 注意

- 主站原有 `/{subscribe_path}/{token}` **未删除**；上线后建议用反代把订阅流量切到本服务，主站路由可留作备份。
- 本服务 **不加载** 主站插件钩子（HookManager 为空实现），若主站插件会改订阅节点，两边输出可能略有差异。
