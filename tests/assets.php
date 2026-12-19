<?php
/**
 * 前台/后台模板规范与 iconfont 使用审计（CLI only）。
 *
 * 用法：
 *   php tests/assets.php             输出违规、缺失图标和汇总，有问题时退出码 1
 *   php tests/assets.php --markdown  额外输出可粘贴到 README 的图标表
 *
 * 扫描范围：根目录入口、admin/、inc/、install/ 的 PHP 模板，以及
 * 根 js/、admin/js/ 中动态生成的图标类。iconfont/demo_index.html 是字体
 * 自带演示页，不计入业务使用；tests/ 中的审计正则也不参与扫描。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('404 Not Found');
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);
$markdown = in_array('--markdown', array_slice($argv, 1), true);
$violations = array();

/** 递归收集指定目录下的文件。 */
function asset_scan_files($directory, $extension) {
    if (!is_dir($directory)) {
        return array();
    }
    $files = array();
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === $extension) {
            $files[] = str_replace('\\', '/', $file->getPathname());
        }
    }
    sort($files);
    return $files;
}

/** 将绝对路径转成适合文档展示的相对路径。 */
function asset_relative($path) {
    global $root;
    return ltrim(str_replace('\\', '/', substr($path, strlen($root))), '/');
}

$php_files = array_merge(
    glob($root . '/*.php') ?: array(),
    asset_scan_files($root . '/admin', 'php'),
    asset_scan_files($root . '/inc', 'php'),
    asset_scan_files($root . '/install', 'php')
);
$js_files = array_merge(
    asset_scan_files($root . '/js', 'js'),
    asset_scan_files($root . '/admin/js', 'js')
);

// ==== 1. 检查 PHP 模板中的内联样式、内联事件和无可信类型的内联脚本 ====
foreach ($php_files as $file) {
    $source = file_get_contents($file);
    if ($source === false) {
        $violations[] = asset_relative($file) . ': 无法读取';
        continue;
    }

    // 只检查 PHP 闭合标签之外的真实 HTML，避免注释和字符串中的正则误报。
    $html = '';
    foreach (token_get_all($source) as $token) {
        if (is_array($token) && $token[0] === T_INLINE_HTML) {
            $html .= $token[1];
        }
    }

    if (preg_match('/<style\b/i', $html)) {
        $violations[] = asset_relative($file) . ': 存在内联 <style>';
    }
    if (preg_match('/\sstyle\s*=\s*["\']/i', $html)) {
        $violations[] = asset_relative($file) . ': 存在 style="" 属性';
    }
    if (preg_match('/\s on(?:click|change|submit|load|error|input|keyup|keydown|mouseover|mouseenter|mouseleave)\s*=\s*["\']/ix', $html)) {
        $violations[] = asset_relative($file) . ': 存在内联事件属性';
    }
    if (preg_match_all('/<script\b([^>]*)>/i', $html, $matches)) {
        foreach ($matches[1] as $attributes) {
            $has_src = preg_match('/\bsrc\s*=/i', $attributes);
            $is_json_ld = preg_match('/\btype\s*=\s*["\']application\/ld\+json["\']/i', $attributes);
            if (!$has_src && !$is_json_ld) {
                $violations[] = asset_relative($file) . ': 存在无 src 的内联 <script>';
            }
        }
    }
}

// ==== 2. 读取字体定义 ====
$font_json = $root . '/iconfont/iconfont.json';
$font = json_decode((string) file_get_contents($font_json), true);
$glyphs = isset($font['glyphs']) && is_array($font['glyphs']) ? $font['glyphs'] : array();
$defined = array();
foreach ($glyphs as $glyph) {
    if (!empty($glyph['font_class'])) {
        $defined[$glyph['font_class']] = isset($glyph['name']) ? $glyph['name'] : '';
    }
}

// ==== 3. 扫描业务代码中的 icon-* 类及首次使用位置 ====
$used = array();
$missing = array();
$icon_files = array_merge($php_files, $js_files);
foreach ($icon_files as $file) {
    $source = file_get_contents($file);
    if ($source === false || !preg_match_all('/icon-([a-zA-Z0-9_-]+)/', $source, $matches, PREG_OFFSET_CAPTURE)) {
        continue;
    }
    $relative = asset_relative($file);
    foreach ($matches[1] as $match) {
        $icon = $match[0];
        $offset = $match[1];
        $line = substr_count(substr($source, 0, $offset), "\n") + 1;
        $location = $relative . ':' . $line;

        if (!isset($used[$icon])) {
            $used[$icon] = array();
        }
        if (count($used[$icon]) < 6 && !in_array($location, $used[$icon], true)) {
            $used[$icon][] = $location;
        }
        if (!isset($defined[$icon])) {
            $missing[$icon][] = $location;
        }
    }
}

$unused = array_values(array_diff(array_keys($defined), array_keys($used)));
$used_defined = array_values(array_intersect(array_keys($defined), array_keys($used)));
$dynamic_icon_prefix = 0;
foreach ($icon_files as $file) {
    $source = (string) file_get_contents($file);
    if (preg_match('/[\'"]icon-[\'"]\s*\./', $source)) {
        $dynamic_icon_prefix++;
        $violations[] = asset_relative($file) . ': 存在动态拼接的 icon- 前缀，需人工确认字体类名';
    }
}

// ==== 4. 输出机器可读摘要和 Markdown ====
echo "Templates scanned: " . count($php_files) . " PHP; " . count($js_files) . " JS\n";
echo "Defined icons: " . count($defined) . "; used and defined: " . count($used_defined)
    . "; unused: " . count($unused) . "; missing: " . count($missing) . "\n";

if ($violations) {
    echo "\n[FAIL] 模板规范问题：\n";
    foreach (array_unique($violations) as $violation) {
        echo " - {$violation}\n";
    }
}
if ($missing) {
    echo "\n[FAIL] 业务代码引用了字体中不存在的图标：\n";
    foreach ($missing as $icon => $locations) {
        echo " - icon-{$icon}: " . implode(', ', array_slice($locations, 0, 4)) . "\n";
    }
}
if (!$violations && !$missing) {
    echo "[PASS] 无内联 style/事件/脚本违规，业务图标全部存在于 iconfont.json。\n";
}

if ($markdown) {
    echo "\n<!-- ICONFONT:AUDIT:START -->\n";
    echo "### 正在使用的图标（" . count($used_defined) . " 个）\n\n";
    echo "| 图标类名 | 字体名称 | 代表位置 |\n|---|---|---|\n";
    foreach ($defined as $class => $name) {
        if (!in_array($class, $used_defined, true)) {
            continue;
        }
        $locations = isset($used[$class]) ? $used[$class] : array();
        $shown = array_slice($locations, 0, 2);
        $extra = count($locations) > 2 ? ' 等' : '';
        echo '| `icon-' . $class . '` | ' . str_replace('|', '\\|', $name)
            . ' | ' . implode('<br>', $shown) . $extra . " |\n";
    }

    echo "\n### 当前未使用的图标（" . count($unused) . " 个）\n\n";
    echo "| 图标类名 | 字体名称 |\n|---|---|\n";
    foreach ($unused as $class) {
        echo '| `icon-' . $class . '` | ' . str_replace('|', '\\|', $defined[$class]) . " |\n";
    }
    echo "\n> 统计不包含 `iconfont/demo_index.html`；未使用只表示当前业务代码未引用，不建议直接裁剪字体。\n";
    echo "<!-- ICONFONT:AUDIT:END -->\n";
}

exit($violations || $missing ? 1 : 0);
