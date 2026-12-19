<?php
/**
 * 媒体库
 * 扫描 uploads/ 全部文件，按日期分组展示，支持搜索/筛选/批量删除
 */
require_once __DIR__ . '/inc/admin-core.php';
require_once __DIR__ . '/../inc/pagination.php';
admin_require_login();

$page_slug = 'media';

// ========== 扫描 uploads/ 目录 ==========
$upload_root = __DIR__ . '/../uploads';
$files = array();
if (is_dir($upload_root)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($upload_root));
    foreach ($it as $f) {
        if ($f->isFile() && in_array(strtolower($f->getExtension()), array('jpg','jpeg','png','gif','webp','bmp'))) {
            $rel = 'uploads/' . str_replace('\\', '/', substr($f->getPathname(), strlen($upload_root) + 1));
            $files[] = array('path'=>$rel,'size'=>$f->getSize(),'mtime'=>$f->getMTime());
        }
    }
}
usort($files, function($a,$b){ return $b['mtime'] - $a['mtime']; });

// ========== DB 关联 ==========
$db_map = array();
foreach (db_query("SELECT mi.id, mi.img_url, mi.post_id, p.post_title FROM meitu_images mi LEFT JOIN meitu_posts p ON mi.post_id = p.id") as $r) {
    $db_map[$r['img_url']] = $r;
}

// ========== 筛选参数 ==========
$filter_tmp = intval($_GET['tmp'] ?? 0);
$search_title = trim($_GET['q'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 40;

// 文章标题搜索 → 查出匹配的 post_id 列表做筛选
$filter_post_ids = array();
if ($search_title !== '') {
    $matched = db_query("SELECT id FROM meitu_posts WHERE post_title LIKE ?", array('%' . $search_title . '%'));
    $filter_post_ids = array_column($matched, 'id');
}

// ========== 按日期分组 + 筛选 ==========
$groups = array();
$filtered_count = 0;
foreach ($files as $f) {
    $is_tmp = strpos($f['path'], 'uploads/tmp/') === 0;

    // 筛选：只看 tmp
    if ($filter_tmp === 1 && !$is_tmp) continue;
    // 筛选：搜索了文章标题 → 只属于匹配文章的
    if (!empty($filter_post_ids)) {
        if ($is_tmp) continue;
        $db_row = $db_map[$f['path']] ?? null;
        if (!$db_row || !in_array(intval($db_row['post_id']), $filter_post_ids)) continue;
    }

    $filtered_count++;

    $dateKey = date('Y-m-d', $f['mtime']);
    $section = $is_tmp ? '_tmp' : $dateKey;

    if (!isset($groups[$section])) {
        $groups[$section] = array(
            'label'  => $is_tmp ? '临时目录（未发布）' : date('Y年m月d日', $f['mtime']),
            'is_tmp' => $is_tmp,
            'date'   => $is_tmp ? '' : $dateKey,
            'items'  => array(),
        );
    }
    $groups[$section]['items'][] = $f;
}

// tmp 组放最前，日期组倒序
uksort($groups, function($a,$b){
    if ($a === '_tmp') return -1;
    if ($b === '_tmp') return 1;
    return strcmp($b, $a);
});

// ========== 分页：各组 items 做 array_slice ==========
$total_pages = max(1, ceil($filtered_count / $per_page));
if ($page > $total_pages) $page = $total_pages;
$offset = ($page - 1) * $per_page;
$end = $offset + $per_page;

$paginated = array();
$pos = 0;
foreach ($groups as $section => $g) {
    $items = $g['items'];
    $count = count($items);
    if ($pos + $count <= $offset || $pos >= $end) { $pos += $count; continue; }
    $start_in_group = max(0, $offset - $pos);
    $len_in_group = min($count, $end - $pos) - $start_in_group;
    $g['items'] = array_slice($items, $start_in_group, $len_in_group);
    if (!empty($g['items'])) $paginated[$section] = $g;
    $pos += $count;
}
$groups = $paginated;

// ========== 统计 ==========
$total_size = 0;
foreach ($files as $f) $total_size += $f['size'];

// 孤儿文件：磁盘有但 DB 没记录
$db_paths = array_flip(array_column($db_map, 'img_url'));
$orphan_files = 0;
foreach ($files as $f) { if (!isset($db_paths[$f['path']])) $orphan_files++; }

// 失效记录：DB 有但磁盘不存在
$disk_paths = array_flip(array_column($files, 'path'));
$orphan_records = 0;
foreach ($db_map as $r) { if (!isset($disk_paths[$r['img_url']])) $orphan_records++; }

function human_size($b){ if($b<1024) return $b.' B'; if($b<1048576) return round($b/1024,1).' KB'; return round($b/1048576,2).' MB'; }
function rel_time($ts){
    $now = time(); $diff = $now - $ts;
    if ($diff < 60) return '刚刚';
    if ($diff < 3600) return floor($diff/60).' 分钟前';
    if ($diff < 86400) return floor($diff/3600).' 小时前';
    if ($diff < 604800) return floor($diff/86400).' 天前';
    return date('Y-m-d', $ts);
}

admin_header(array('title' => '媒体库', 'slug' => 'media', 'css' => array('media')));

// 视图所需变量：$search_title $filter_tmp $files $total_size $db_map
// $orphan_files $orphan_records $groups $total_pages $filtered_count $page $per_page
include __DIR__ . '/views/media.php';

admin_footer(array('js' => array('media')));
