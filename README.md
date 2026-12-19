<div align="center">

## 美图库【Meitu-Gallery】 - 高清美图瀑布流展示

一个精美的响应式图片瀑布流展示网页，支持灯箱浏览、自动播放、键盘导航等功能。

</div>

## 主题预览

> 效果预览
![预览图片](image/screenshot/image1.png?raw=true)
![预览图片](image/screenshot/image2.png?raw=true)

## 功能

- 首页 SSR 全图瀑布流，全站图片首屏直出 + `loading="lazy"` 视口外延迟加载
- 路由：`/detail/ID`、`/list/page/N`、`/list`、`/sitemap.xml`、`/robots.txt`；旧 URL 自动 301
- SEO：TDK、canonical、OpenGraph、JSON-LD（Article + BreadcrumbList）、图片扩展 sitemap
- 后台：文章/图片/媒体库/广告/设置/水印/图床/备份/DB 工具
- 缓存：公开 API 60 秒文件缓存，TTL 可配，写后立即失效
- 安全：CSRF、限流、敏感目录 404、安装后 `/install/` 整体拒绝、uploads 禁止脚本执行

---

## 环境要求

| 项 | 要求 |
|---|---|
| **PHP** | 7.3 ~ 8.3 全兼容，推荐 **8.0+**（严格类型检查更稳） |
| 扩展 | pdo_sqlite、sqlite3、json、session、mbstring、curl、gd |
| Web | Nginx / Apache（需支持伪静态） |
| 写权限 | `data/`、`uploads/` |

---

## 安装

1. 打开根目录 `config.php`，域名留空自动检测（默认就好）。
2. 访问 `/install/index.php`，向导式执行。数据库不存在会自动跳转安装。
3. 后台路径 `/admin/login.php`。
4. 默认账号 **admin / admin**，**首次登录立即改密**。

安装成功后根目录生成 `install.lock`，入口自动锁定。 

---

## 伪静态（必做，否则新 URL 不生效）

所有规则写在 [nginx.htaccess]，打开文件按顶部注释操作。

| 服务器 | 怎么搞 |
|---|---|
| **phpStudy** | vhost 的 `location / { }` 里加一行 `include`（路径改成你的项目实际路径），文件里有完整示例 |
| **Apache** | 项目根的 `.htaccess` 已自动生效，不用额外操作 |
| **宝塔面板（Nginx）** | **分两步，粘到两个不同位置**（别粘同一个框）：<br>① 网站→点击站点→设置→**伪静态** → 粘文件里【宝塔·伪静态粘贴区】那段<br>② 网站→点击站点→设置→**配置文件** → 打开后在 `server { }` 大括号内（`location ~ \.php$` 之前）粘【宝塔·配置文件粘贴区】那段<br>主配置里的 PHP 解析段（`location ~ \.php$ { fastcgi_pass ... }`）**不要动、不要删** |

---

### 交互优化

- **悬浮箭头**：灯箱内左右两侧悬浮导航箭头
- **键盘快捷键**：
  - `←` / `→`：上一张/下一张
  - `ESC`：关闭灯箱
  - `空格`：播放/暂停
  - `F`：全屏切换
- **返回顶部**：滚动后显示返回顶部按钮
- **布局切换**：移动端支持单栏/双栏切换

---

## 测试命令

```bash
# 前台 HTTP 全链路（73 项，替换 <你的域名>）
php tests/frontend.php --base=http://<你的域名>

# 后台 smoke（15 页，不触库）
php tests/smoke.php

# URL helper / 缓存代际逻辑
php tests/units.php

# 列表 SEO 多页（隔离临时 SQLite 副本）
php tests/pagination.php
```

---

## 目录速查

```
├── index.php · list.php · detail.php       前台入口
├── sitemap.php · robots.php · stats.php     sitemap / robots / 统计 loader 出口
├── admin/                                   后台（login · dashboard · posts · media · ...）
├── func/                                    db · functions · seo · cache · security · backup · picbed · watermark
├── inc/                                     公共组件（header / footer / meta 等，禁止直接访问）
├── api/                                     JSON API（index · list · detail · config）
├── js/ · css/ · admin/js/ · admin/css/      静态资源
├── install/                                 安装向导 + schema.sql
├── data/                                    运行时：database.db · backups · cache · logs · security
├── uploads/                                 用户图片（YYYY/MM/DD/）
├── tests/                                   smoke · frontend · units · pagination
├── nginx.htaccess · .htaccess               伪静态与安全头（两种部署）
├── config.php · .gitignore                   配置文件 / Git 忽略规则
└── README.md
```

---

## 缓存 & OPcache

| 层 | 说明 |
|---|---|
| **内容缓存** | 公开 API 默认 60 秒，`$site_config['public_cache_ttl']` 可调（0 关闭）；代际版本防旧请求回写；所有 `db_exec()` 写操作后自动失效。**HTML 不做整页缓存**（canonical/404/noindex 需实时准确）。 |
| **OPcache** | 强烈建议开启（`opcache.enable=1`）。只加速 PHP 字节码，不缓存内容。 |
| **SQLite 优化** | 数据库 > 几千张图时建议缩略图 + CDN；当前索引已覆盖主要查询。 |

**开启**：phpStudy → PHP 扩展 → 勾选 "Zend OPcache" → 重启 PHP 服务。
**宝塔面板**：PHP 设置 → 扩展安装 → OPcache → 立即重启。
---

## 重装

- 删除 `install.lock` 和 `/data/database.db`。
- 重进后台 `/admin/login.php`。

---

## 备份恢复

- 后台「备份管理」一键快照 + 下载；每周自动备份，保留最新 20 份。
- 恢复：停 PHP → 替换 `data/database.db`（连同 `-wal` / `-shm`）→ 启动。**当前无一键恢复按钮**。
- `uploads/` 图片需单独备份。

---

## 路线图（均未实现）

搜索 · 标签/分类 · 相关推荐 · WebP/AVIF · 缩略图 · 批量媒体 · 重复图检测 · 后台一键恢复 · 细粒度权限/2FA · 对象存储 · MySQL/PostgreSQL · Redis

---
