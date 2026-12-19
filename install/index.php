<?php
/**
 * /install/index.php — 安装向导
 *
 * 安全机制：
 *   - 首次安装成功后，根目录写 install.lock
 *   - 之后任何人访问本文件（除 action=check）都被拒绝（一刀切，无登录态）
 *   - 管理员重装：手动删除根目录 install.lock
 *   - 重置数据库：不走这里，由 admin/db.php DROP + 清锁 + 跳本页
 *
 * 前置守卫（func/db.php）：
 *   - DB 不存在的非 install 页面 → 跳本页 ?action=check
 */

// 安装/重装会替换全部公开内容；缓存函数不依赖数据库，可安全提前加载。
require_once __DIR__ . '/../func/cache.php';

$db_path  = __DIR__ . '/../data/database.db';
$lock_path = __DIR__ . '/../install.lock';
$db_dir   = dirname($db_path);
$mode     = $_GET['action'] ?? 'check';

// ========== 安装后统一 404 ==========
// 旧版本只对非 check 动作返回 403，导致 Nginx 的 PHP location 仍可执行
// 环境检查页。现在只要 install.lock 存在，整个安装入口都不对外暴露。
// 管理员确需重装时，按 README 先备份，再手动删除 install.lock。
if (file_exists($lock_path)) {
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>404 Not Found</title></head><body><h1>404 Not Found</h1></body></html>';
    exit;
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>美图库 · 系统安装</title>
<link rel="stylesheet" href="install.css">
</head>
<body>
<div class="card">

<?php
// 能执行到这里说明 install.lock 不存在：显示环境检查或安装表单。
if ($mode === 'check'):

  $checks = array(
      'PHP >= 7.3'     => PHP_VERSION_ID >= 70300,
      'PDO + SQLite'   => extension_loaded('pdo_sqlite'),
      'JSON 扩展'      => extension_loaded('json'),
      'Session 扩展'   => extension_loaded('session'),
      'data/ 目录可写' => is_dir($db_dir) && is_writable($db_dir),
  );
  $all_ok = true;
  foreach ($checks as $ok) $all_ok = $all_ok && $ok;

  $db_exists = file_exists($db_path);
  $lock_on   = file_exists($lock_path);
?>
  <div class="brand">
    <div class="brand-logo">Pic</div>
    <h2 class="brand-title">美图库</h2>
    <p class="brand-sub">系统安装向导 · 环境检查</p>
  </div>

  <div class="section">
    <div class="section-title">运行环境</div>
    <ul class="check-list">
      <?php foreach ($checks as $label => $ok): $all_ok = $all_ok && $ok; ?>
        <li class="<?php echo $ok ? 'ok' : 'err'; ?>">
          <span class="ic"><?php echo $ok ? '✓' : '✗'; ?></span>
          <span><?php echo htmlspecialchars($label); ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>

  <div class="section">
    <div class="section-title">安装状态</div>
    <div class="status-bar">
      <span>数据库文件：<?php echo $db_exists ? '✅ 已存在' : '⚠️ 安装时自动创建'; ?></span>
      <span class="tag <?php echo $lock_on ? 'locked' : 'new'; ?>">
        <?php echo $lock_on ? '🔒 已锁定' : '🆕 可安装'; ?>
      </span>
    </div>
  </div>

  <?php if ($lock_on): ?>
    <div class="error-box">⚠️ 系统已安装。如需重装请手动删除根目录 install.lock。</div>
  <?php elseif (!$all_ok): ?>
    <div class="error-box">✗ 请先修复标记红叉的环境问题，再继续安装。</div>
  <?php else: ?>
    <a class="btn" href="?action=install">🚀 开始安装</a>
  <?php endif; ?>

<?php
// ========== 全新安装（DROP + CREATE + SEED + 写锁）==========
elseif ($mode === 'install'):
?>
  <div class="brand">
    <div class="brand-logo">⚙</div>
    <h2 class="brand-title">正在安装...</h2>
    <p class="brand-sub">初始化数据库 · 写入默认配置</p>
  </div>

<?php
  try {
      // 0. 所有准备工作在 PDO 之前（此时不创建 database.db）
      if (!is_dir($db_dir)) mkdir($db_dir, 0755, true);
      if (!is_writable($db_dir)) throw new Exception($db_dir . ' 目录不可写');

      // 清空旧站点的公开 API 缓存，再替换数据库。
      cache_clear_public();

      // 清掉可能的旧半成品
      if (file_exists($db_path)) @unlink($db_path);
      if (file_exists($db_path . '-wal')) @unlink($db_path . '-wal');
      if (file_exists($db_path . '-shm')) @unlink($db_path . '-shm');

      // 1. 读 schema.sql（不触发 PDO）
      $sql = file_get_contents(__DIR__ . '/schema.sql');
      if ($sql === false || trim($sql) === '') {
          throw new Exception('schema.sql 无法读取');
      }

      // 2. 读 seed.php （不触发 PDO）
      if (!file_exists(__DIR__ . '/seed.php')) {
          throw new Exception('seed.php 不存在');
      }

      // --- 到这里所有准备工作完成，才第一次触发 PDO（此时才创建 database.db）---

      // 3. 建连接 → 创建 database.db 文件
      $pdo = new PDO('sqlite:' . $db_path);
      $pdo->exec('PRAGMA foreign_keys = OFF');

      // 4. 跑 schema.sql → DROP + CREATE 5 张表
      foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
          if (trim($stmt)) $pdo->exec($stmt);
      }
      $pdo->exec('PRAGMA foreign_keys = ON');

      // 5. 跑 seed.php → admin + 13 项配置
      $is_silent = true;
      require __DIR__ . '/seed.php';

      // 6. 释放连接（Windows 上尽早关）
      $pdo = null;
      unset($pdo);

      // 6.5 清理旧 session（防止浏览器带着旧 admin 登录态进新库）
      // 注意 Windows 下 session_destroy() 可能因为文件锁卡住，先 write_close
      if (session_status() === PHP_SESSION_ACTIVE) {
          $_SESSION = array();
          if (ini_get('session.use_cookies')) {
              $p = session_get_cookie_params();
              setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
          }
          @session_write_close(); // 先释放文件锁
          @session_destroy();      // 再销毁（不会再卡）
      }

      // 7. 最后一步：写锁 —— lock 存在 = 安装成功（这是唯一标志）
      file_put_contents($lock_path, date('Y-m-d H:i:s'));

  } catch (Exception $e) {
      // 任何失败 → 清掉半成品 database.db（lock 没写，所以下次可以重跑）
      if (file_exists($db_path) && !file_exists($lock_path)) {
          @unlink($db_path);
          @unlink($db_path . '-wal');
          @unlink($db_path . '-shm');
      }
      echo '<div class="error-box">❌ 安装失败：' . htmlspecialchars($e->getMessage()) . '</div>';
      exit;
  }
?>
  <ul class="result-list">
    <li class="ok"><span class="ic">✓</span>数据库表结构已创建</li>
    <li class="ok"><span class="ic">✓</span>默认配置已写入</li>
    <li class="ok"><span class="ic">✓</span>管理员账号已就绪</li>
    <li class="ok"><span class="ic">✓</span>安装锁已写入</li>
  </ul>

  <div class="info-row">
    <div class="info-card">
      <div class="info-label">后台地址</div>
      <div class="info-value"><span class="path">/admin/</span></div>
    </div>
    <div class="info-card">
      <div class="info-label">默认账号</div>
      <div class="info-value">admin <span class="info-separator">/</span> admin</div>
    </div>
  </div>
  <a class="btn" href="../admin/login.php">前往后台登录</a>

<?php
// ========== 无效 action ==========
else:
?>
  <h1 class="page-title">无效参数</h1>
  <p class="page-sub">请返回环境检查页重新开始</p>
  <a class="btn" href="index.php">← 返回检查</a>
<?php endif; ?>

</div>
</body>
</html>
