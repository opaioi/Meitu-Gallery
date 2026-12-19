<?php
/**
 * 广告管理 —— 控制器
 * 两种位置：banner（顶部横幅）、insert（瀑布流插入）
 * PRG 防刷新重复提交
 * 视图：admin/views/ad.php
 */
require_once __DIR__ . '/inc/admin-core.php';
admin_require_login();

// ===== POST → 全部重定向回 GET =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = intval($_POST['id'] ?? 0);
        $pos = trim($_POST['ad_position'] ?? 'banner');
        $ad_id = trim($_POST['ad_id'] ?? '');
        $ad_img = trim($_POST['ad_img'] ?? '');
        $ad_url = trim($_POST['ad_url'] ?? '');
        $ad_sort = intval($_POST['ad_sort'] ?? 0);
        $ad_status = (($_POST['ad_status'] ?? '0') === '1') ? 1 : 0;

        if ($id) {
            db_exec("UPDATE meitu_ads SET ad_id=?, ad_img=?, ad_url=?, ad_position=?, ad_sort=?, ad_status=? WHERE id=?",
                array($ad_id, $ad_img, $ad_url, $pos, $ad_sort, $ad_status, $id));
            $flash_msg = '广告已更新';
        } else {
            db_exec("INSERT INTO meitu_ads (ad_id, ad_img, ad_url, ad_position, ad_sort, ad_status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)",
                array($ad_id, $ad_img, $ad_url, $pos, $ad_sort, $ad_status, date('Y-m-d H:i:s')));
            $flash_msg = '广告已添加';
        }
        header('Location: ad.php?flash=' . urlencode($flash_msg));
        exit;
    }

    if ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($id) db_exec("DELETE FROM meitu_ads WHERE id = ?", array($id));
        header('Location: ad.php?flash=' . urlencode('已删除'));
        exit;
    }

    if ($action === 'toggle') {
        $id = intval($_POST['id'] ?? 0);
        if ($id) db_exec("UPDATE meitu_ads SET ad_status = CASE WHEN ad_status = 1 THEN 0 ELSE 1 END WHERE id = ?", array($id));
        header('Location: ad.php');
        exit;
    }

    header('Location: ad.php');
    exit;
}

// ===== GET 渲染 =====
$flash = '';
if (!empty($_GET['flash'])) {
    $flash = '<div class="flash flash-success">' . e($_GET['flash']) . '</div>';
}

$edit_ad = null;
if (!empty($_GET['edit'])) {
    $edit_ad = db_fetch("SELECT * FROM meitu_ads WHERE id = ?", array(intval($_GET['edit'])));
}

$all_ads = db_query("SELECT * FROM meitu_ads ORDER BY ad_position ASC, ad_sort ASC, id ASC");
$banner_ads = array_values(array_filter($all_ads, function($a) { return $a['ad_position'] === 'banner'; }));
$insert_ads = array_values(array_filter($all_ads, function($a) { return $a['ad_position'] === 'insert'; }));

admin_header(array('title' => '广告管理', 'slug' => 'ads', 'css' => array('poster')));

// 视图所需变量：$flash $edit_ad $banner_ads $insert_ads
include __DIR__ . '/views/ad.php';

admin_footer(array('js' => array('poster')));
