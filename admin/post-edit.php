<?php
/**
 * 写文章 / 编辑文章 / 继续编辑草稿
 */
require_once __DIR__ . '/inc/admin-core.php';
admin_require_login();

$page_slug = 'post-new';
$edit_id = intval($_GET['id'] ?? 0);
$post = null; $images = array();
if ($edit_id) {
    $post = db_fetch("SELECT * FROM meitu_posts WHERE id = ?", array($edit_id));
    if ($post) {
        $images = db_query("SELECT * FROM meitu_images WHERE post_id = ? ORDER BY img_sort ASC, id ASC", array($edit_id));
    } else { header('Location: posts.php'); exit; }
}

$default_title = $post['post_title'] ?? '';
$default_date = $post['post_date'] ?? date('Y-m-d H:i:s');
$default_status = intval($post['post_status'] ?? 1);
$is_draft = $post && $default_status == 0;
$is_published = $post && $default_status == 1;
$page_title = $post ? ($is_draft ? '编辑草稿 #' : '编辑文章 #') . $edit_id : '写文章';

admin_header(array('title' => $page_title, 'slug' => 'post-new', 'css' => array('postedit')));

// 视图所需变量：$edit_id $post $images $default_title $default_date
// $default_status $is_draft $is_published
include __DIR__ . '/views/post-edit.php';

admin_footer(array('js' => array('postedit')));
