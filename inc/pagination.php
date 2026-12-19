<?php
/**
 * 通用分页组件（WordPress paginate_links 风格）
 *
 * 规则：
 *   ‹上一页  [1]  …  [当前页前后各 1 页]  …  [末页]  下一页›
 *   总页数 <= 11 时全部显示
 *
 * 用法：
 *   pagination(array(
 *       'total'      => 198,
 *       'page'       => 2,
 *       'per_page'   => 20,
 *       'base_url'   => 'posts.php',
 *       'add_params' => array('kw'=>'搜索词'),
 *       'class'      => 'admin',
 *       'extra_class' => 'db-pagination', // 可选：追加到 nav 的样式类
 *       'show_disabled' => false,         // 可选：是否输出不可用的上一页/下一页
 *   ));
 */
require_once __DIR__ . '/_guard.php';

function pagination($opts) {
    $total      = max(0, intval($opts['total'] ?? 0));
    $page       = max(1, intval($opts['page'] ?? 1));
    $per_page   = max(1, intval($opts['per_page'] ?? 12));
    $total_pages = max(1, ceil($total / $per_page));
    if ($page > $total_pages) $page = $total_pages;

    $class    = $opts['class'] ?? 'front';
    $base_url = $opts['base_url'] ?? basename($_SERVER['PHP_SELF']);
    $extra_class = $opts['extra_class'] ?? '';
    $show_disabled = array_key_exists('show_disabled', $opts) ? (bool)$opts['show_disabled'] : true;
    $mid_size = 1;  // 当前页前后各显示几页（WordPress 默认 1）
    $end_size = 1;  // 首尾各显示几页（WordPress 默认 1）

    // 保留额外 GET 参数
    $qs_params = array();
    if (!empty($opts['add_params'])) {
        foreach ($opts['add_params'] as $k => $v) {
            if ($v !== '' && $v !== null) $qs_params[$k] = $v;
        }
    }
    $qs_str = '';
    if (!empty($qs_params)) {
        $qs_str = '&' . http_build_query($qs_params);
    }

    // ==== WordPress 风格页码窗口 ====
    $links = array();

    if ($total_pages <= 11) {
        // 全部显示
        for ($i = 1; $i <= $total_pages; $i++) {
            $links[] = $i;
        }
    } else {
        // 首
        for ($i = 1; $i <= $end_size; $i++) {
            $links[] = $i;
        }
        // 省略号（首和窗口之间）
        $left_window  = max(1, $page - $mid_size);
        $right_window = min($total_pages, $page + $mid_size);

        if ($left_window > $end_size + 1) {
            $links[] = '...';
        }
        // 窗口
        for ($i = $left_window; $i <= $right_window; $i++) {
            $links[] = $i;
        }
        // 省略号（窗口和尾之间）
        if ($right_window < $total_pages - $end_size) {
            $links[] = '...';
        }
        // 尾
        for ($i = $total_pages - $end_size + 1; $i <= $total_pages; $i++) {
            $links[] = $i;
        }
    }

    // ==== HTML 输出 ====
    $cls = 'pagination pagination-' . $class;
    if ($extra_class !== '') {
        $cls .= ' ' . preg_replace('/[^A-Za-z0-9 _-]/', '', (string)$extra_class);
    }
    echo '<nav class="' . trim($cls) . '" aria-label="分页">';

    // 上一页
    $prev_url = $base_url . '?page=' . max(1, $page - 1) . $qs_str;
    if ($page > 1) {
        echo '<a href="' . htmlspecialchars($prev_url) . '" class="prev" rel="prev">‹ 上一页</a>';
    } elseif ($show_disabled) {
        echo '<span class="prev disabled">‹ 上一页</span>';
    }

    // 页码
    foreach ($links as $i) {
        if ($i === '...') {
            $dots_url = $base_url . '?page=';
            if ($links[0] !== '...') {
                // 第一个省略号：往前跳一个
                $pos = array_search('...', $links);
                $prev = 1;
                for ($k = 0; $k < $pos; $k++) { if (is_int($links[$k])) $prev = $links[$k]; }
                $dots_url .= max(1, $prev);
            } else {
                $dots_url .= max(1, $page - 3);
            }
            echo '<a href="' . htmlspecialchars($dots_url . $qs_str) . '" class="dots" title="更多页">…</a>';
        } elseif ($i === $page) {
            echo '<span class="current">' . $i . '</span>';
        } else {
            echo '<a href="' . htmlspecialchars($base_url . '?page=' . $i . $qs_str) . '">' . $i . '</a>';
        }
    }

    // 下一页
    $next_url = $base_url . '?page=' . min($total_pages, $page + 1) . $qs_str;
    if ($page < $total_pages) {
        echo '<a href="' . htmlspecialchars($next_url) . '" class="next" rel="next">下一页 ›</a>';
    } elseif ($show_disabled) {
        echo '<span class="next disabled">下一页 ›</span>';
    }

    echo '</nav>';
    if (!isset($opts['show_info']) || $opts['show_info']) {
        echo '<p class="pagination-info">共 ' . $total . ' 条 · 第 ' . $page . '/' . $total_pages . ' 页</p>';
    }
}
