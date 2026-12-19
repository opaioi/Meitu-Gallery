<?php
/**
 * 所有文章 - 支持批量删除（AJAX）
 */
require_once __DIR__ . '/inc/admin-core.php';
require_once __DIR__ . '/../inc/pagination.php';
admin_require_login();

$page_slug = 'posts';
$flash = '';

// 仅处理状态切换
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = intval($_POST['id'] ?? 0);
    if ($action === 'toggle_status' && $id) {
        db_exec("UPDATE meitu_posts SET post_status = CASE WHEN post_status = 1 THEN 0 ELSE 1 END WHERE id = ?", array($id));
        $flash = '<div class="flash flash-success">状态已切换</div>';
    }
}

// 搜索
$kw = trim($_GET['kw'] ?? '');
$where = '';
$args = array();
if ($kw !== '') { $where = ' WHERE p.post_title LIKE ? '; $args[] = '%' . $kw . '%'; }

// 分页
$per_page = max(1, min(50, intval($_GET['per_page'] ?? 10)));
$page = max(1, intval($_GET['page'] ?? 1));

// 总数（用于分页器）—— 与列表共用 $where / $args
$count_row = db_fetch("SELECT COUNT(*) AS c FROM meitu_posts p" . $where, $args);
$total_filtered = intval($count_row['c']);
$total_pages = max(1, ceil($total_filtered / $per_page));
if ($page > $total_pages) $page = $total_pages;
$offset = ($page - 1) * $per_page;

// 本页数据（$per_page / $offset 已在上方强转 int，可安全拼接）
$posts = db_query("SELECT p.*, (SELECT COUNT(*) FROM meitu_images WHERE post_id = p.id) as img_count FROM meitu_posts p " . $where . " ORDER BY p.id DESC LIMIT $per_page OFFSET $offset", $args);
$total_posts = (int)db()->query("SELECT COUNT(*) FROM meitu_posts")->fetchColumn();
$filtered_count = $total_filtered;

admin_header(array('title' => '所有文章', 'slug' => 'posts', 'css' => array('posts')));

// 视图所需变量：$flash $kw $per_page $posts $total_pages $page $filtered_count $total_posts
include __DIR__ . '/views/posts.php';

admin_footer(array('js' => array('posts')));
