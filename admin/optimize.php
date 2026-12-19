<?php
/**
 * 优化工具 — 每项独立扫描 + 独立清理
 * WP 风格：每工具一张 wp-card 卡片，左 label / 右按钮
 */

// ============================================================
// AJAX 扫描入口：直接在 require admin-core 之前处理
// 原因：admin-core.php 的 session_start() 在某些环境下可能输出 Warning
// 这些 Warning 会污染 JSON → fetch().json() 解析失败
// 提前处理可以完全避开 admin-core 的任何输出
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action']) && strpos($_POST['action'], 'scan_') === 0) {
    error_reporting(0);
    require_once __DIR__ . '/inc/admin-core.php';  // session_start + DB 初始化
    admin_require_login();                          // 需要登录

    header('Content-Type: application/json; charset=utf-8');
    $act = $_POST['action'];

    switch ($act) {
        case 'scan_tmp':
            $tmpdir = __DIR__ . '/../uploads/tmp';
            $c = 0; $s = 0;
            if (is_dir($tmpdir)) { foreach (glob($tmpdir.'/*') as $f) { if (is_file($f)) { $c++; $s += filesize($f); } } }
            echo json_encode(array('count'=>$c, 'size_mb'=>round($s/1024/1024,2))); exit;
        case 'scan_drafts':
            $ids = db()->query("SELECT id FROM meitu_posts WHERE post_status = 0 AND post_title = ''")->fetchAll(PDO::FETCH_COLUMN);
            $empty = 0;
            foreach ($ids as $pid) { if ((int)db()->query("SELECT COUNT(*) FROM meitu_images WHERE post_id=$pid")->fetchColumn() === 0) $empty++; }
            echo json_encode(array('count'=>$empty)); exit;
        case 'scan_orphan-files':
            $root = __DIR__ . '/../uploads';
            $urls = db()->query("SELECT img_url FROM meitu_images")->fetchAll(PDO::FETCH_COLUMN);
            $set = array_flip($urls);
            $c = 0; $s = 0;
            if (is_dir($root)) {
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
                foreach ($it as $f) {
                    if (!$f->isFile()) continue;
                    $path_fwd = str_replace('\\', '/', $f->getPathname());
                    if (strpos($path_fwd, '/tmp/') !== false) continue;
                    $rel = str_replace(__DIR__ . '/../', '', $path_fwd);
                    if (!isset($set[$rel])) { $c++; $s += $f->getSize(); }
                }
            }
            echo json_encode(array('count'=>$c, 'size_mb'=>round($s/1024/1024,2))); exit;
        case 'scan_orphan-records':
            $rows = db_query("SELECT id, img_url FROM meitu_images");
            $c = 0;
            foreach ($rows as $r) { if (strpos($r['img_url'],'uploads/')===0 && !file_exists(__DIR__.'/../'.$r['img_url'])) $c++; }
            echo json_encode(array('count'=>$c)); exit;
        case 'scan_db':
            $db_file = __DIR__ . '/../data/database.db';
            echo json_encode(array('size_kb' => file_exists($db_file) ? round(filesize($db_file)/1024,1) : 0)); exit;
    }
    echo json_encode(array('success'=>false, 'error'=>'未知 action: '.$act)); exit;
}

// ============================================================
// 页面渲染入口（非 AJAX 扫描请求）
// ============================================================
require_once __DIR__ . '/inc/admin-core.php';
admin_require_login();

$msg = '';

// 清理操作（普通表单 POST，处理后继续渲染 HTML 显示 $msg）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    $act = $_POST['action'];

    if ($act === 'clean_tmp') {
        $tmpdir = __DIR__ . '/../uploads/tmp';
        $cutoff = intval($_POST['cutoff'] ?? 0);
        $ts = $cutoff > 0 ? time() - $cutoff*3600 : 0;
        $total = 0; $size = 0;
        foreach (glob($tmpdir.'/*') as $f) {
            if (!is_file($f)) continue;
            if ($ts > 0 && filemtime($f) >= $ts) continue;
            $size += filesize($f); @unlink($f); $total++;
        }
        $msg = "✅ 清理 tmp $total 个（" . round($size/1024/1024,2) . " MB）";
    } elseif ($act === 'clean_drafts') {
        $ids = db()->query("SELECT id FROM meitu_posts WHERE post_status = 0 AND post_title = ''")->fetchAll(PDO::FETCH_COLUMN);
        $total = 0;
        foreach ($ids as $pid) { if ((int)db()->query("SELECT COUNT(*) FROM meitu_images WHERE post_id=$pid")->fetchColumn() === 0) { db_exec("DELETE FROM meitu_posts WHERE id=?", array($pid)); $total++; } }
        $msg = "✅ 清理空草稿 $total 篇";
    } elseif ($act === 'clean_orphan-files') {
        $root = __DIR__ . '/../uploads';
        $urls = db()->query("SELECT img_url FROM meitu_images")->fetchAll(PDO::FETCH_COLUMN);
        $set = array_flip($urls);
        $total = 0; $size = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
        foreach ($it as $f) {
            if (!$f->isFile()) continue;
            if (strpos($f->getPathname(), '/tmp/') !== false) continue;
            $rel = str_replace(__DIR__ . '/../', '', str_replace('\\','/',$f->getPathname()));
            if (!isset($set[$rel])) { $size += $f->getSize(); @unlink($f->getPathname()); $total++; }
        }
        $msg = "✅ 清理孤儿磁盘文件 $total 个（" . round($size/1024/1024,2) . " MB）";
    } elseif ($act === 'clean_orphan-records') {
        $rows = db_query("SELECT id, img_url FROM meitu_images");
        $total = 0;
        foreach ($rows as $r) { if (strpos($r['img_url'],'uploads/')===0 && !file_exists(__DIR__.'/../'.$r['img_url'])) { db_exec("DELETE FROM meitu_images WHERE id=?", array($r['id'])); $total++; } }
        $msg = "✅ 清理失效图片记录 $total 条";
    } elseif ($act === 'vacuum') {
        $before = filesize(__DIR__ . '/../data/database.db');
        db()->exec("VACUUM");
        $after = filesize(__DIR__ . '/../data/database.db');
        $msg = "✅ VACUUM 省 " . round(($before-$after)/1024,1) . " KB";
    }
}

$page_slug = 'optimize';
admin_header(array('title' => '清理优化', 'slug' => 'optimize', 'css' => array('optimize')));

// 视图所需变量：$msg（GET 错误提示由视图按原逻辑读取）
include __DIR__ . '/views/optimize.php';

admin_footer(array('js' => array('optimize')));
