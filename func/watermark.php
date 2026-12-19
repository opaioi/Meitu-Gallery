<?php
/**
 * 图片水印引擎（从 watercolor / WP-Watermark.php 移植，去除 WordPress 依赖）
 *
 * 特性：
 *   - 文字水印（TTF 字体）/ 图片水印（PNG 透明底最佳）
 *   - 九宫格位置 + 水平/垂直微调
 *   - 透明度、文字大小/颜色、JPEG 质量
 *   - 小于最小宽高的图跳过；动态 GIF 跳过（避免破坏动画）
 *   - 支持 JPEG / PNG / GIF / WebP / BMP
 *
 * 配置统一存 meitu_options 的 watermark_config（JSON），见 watermark_config()。
 */

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

if (!defined('MEITU_WATERMARK_FONT_DIR')) {
    // 自带字体与固定预览底图均放在 admin/watermark/（与后端放一起）
    define('MEITU_WATERMARK_FONT_DIR', __DIR__ . '/../admin/watermark/font');
}

/**
 * 默认配置
 */
function watermark_defaults() {
    return array(
        'enabled'      => 0,            // 总开关：默认关闭，必须手动开启
        'type'         => 'text',       // text | image
        'text'         => '',           // 空则用站点标题
        'font'         => 'arial.ttf',  // watercolor/font 下的文件名
        'size'         => 20,           // 文字像素
        'color'        => '#ffffff',     // 文字颜色
        'opacity'      => 80,            // 0-100
        'position'     => 9,            // 1-9（左下→右下，3x3）
        'offset_x'     => 10,           // 水平微调 px
        'offset_y'     => 10,           // 垂直微调 px
        'min_width'    => 300,           // 小于该宽度不处理
        'min_height'   => 300,           // 小于该高度不处理
        'jpeg_quality' => 90,           // JPEG 输出质量
        'image'        => '',           // 图片水印路径（相对项目根，如 uploads/watermark/logo.png）
        'image_scale'  => 20,           // 图片水印宽度占原图宽度的百分比
    );
}

/**
 * 读取配置（合并默认值）
 * my_option 会自动 json_decode；旧库无值时返回默认。
 */
function watermark_config() {
    $saved = my_option('watermark_config', array());
    if (!is_array($saved)) $saved = array();
    return array_merge(watermark_defaults(), $saved);
}

/**
 * 保存配置（JSON 单 key，避免 options 表膨胀）
 */
function watermark_save_config($cfg) {
    $json = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $exists = db_fetch("SELECT id FROM meitu_options WHERE opt_key = ?", array('watermark_config'));
    if ($exists) {
        db_exec("UPDATE meitu_options SET opt_value = ? WHERE id = ?", array($json, $exists['id']));
    } else {
        db_exec(
            "INSERT INTO meitu_options (opt_key, opt_value, opt_desc) VALUES (?, ?, ?)",
            array('watermark_config', $json, '图片水印配置（JSON）')
        );
    }
    my_option_flush_cache();
}

/**
 * 字体列表（内置 + 自定义 + 操作系统中文字体）
 * @return array 文件名 => 绝对路径
 */
function watermark_fonts() {
    $fonts = array();

    // 1) 自带字体目录（用户也可往这里放自定义 .ttf/.otf）
    $dirs = array(
        MEITU_WATERMARK_FONT_DIR,
    );
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) continue;
        foreach (scandir($dir) as $file) {
            if (!preg_match('/\.(ttf|otf)$/i', $file)) continue;
            if (!isset($fonts[$file])) $fonts[$file] = $dir . '/' . $file;
        }
    }

    // 2) 操作系统常见中文字体（解决中文水印变方框）
    $system_fonts = array(
        // Windows
        'msyh.ttc'    => 'C:/Windows/Fonts/msyh.ttc',
        'msyhbd.ttc'  => 'C:/Windows/Fonts/msyhbd.ttc',
        'simhei.ttf'  => 'C:/Windows/Fonts/simhei.ttf',
        'simsun.ttc'  => 'C:/Windows/Fonts/simsun.ttc',
        // Linux（宝塔 / 常见发行版）
        'NotoSansCJK-Regular.ttc' => '/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc',
        'wqy-zenhei.ttc'          => '/usr/share/fonts/truetype/wqy/wqy-zenhei.ttc',
        'simhei.ttf.linux'        => '/usr/share/fonts/truetype/simhei.ttf',
    );
    foreach ($system_fonts as $label => $path) {
        if (is_file($path) && !isset($fonts[$label])) {
            $fonts[$label] = $path;
        }
    }

    return $fonts;
}

/**
 * 判断字体是否可能包含中文字形
 * 通过已知 CJK 字体文件名识别（比解析 TTF cmap 表轻量）
 */
function watermark_font_supports_cjk($path) {
    $name = strtolower(basename($path));
    $cjk_keywords = array('msyh', 'simhei', 'simsun', 'simkai', 'fangsong', 'kaiti',
                          'notosanscjk', 'notoserifcjk', 'wqy', 'sourcehansans', 'sourcehanserif',
                          'pingfang', 'hiragino', 'stheiti', 'droid sans fallback');
    foreach ($cjk_keywords as $kw) {
        if (strpos($name, $kw) !== false) return true;
    }
    return false;
}

/**
 * 十六进制颜色 → RGB
 */
function watermark_hex2rgb($hex) {
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    }
    if (strlen($hex) !== 6 || !ctype_xdigit($hex)) return array(255, 255, 255);
    return array(hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
}

/**
 * 根据 mime 创建图像资源
 */
function watermark_create_image($file, $mime) {
    switch ($mime) {
        case 'image/jpeg': return @imagecreatefromjpeg($file);
        case 'image/png':  return @imagecreatefrompng($file);
        case 'image/gif':  return @imagecreatefromgif($file);
        case 'image/webp': return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : null;
        case 'image/bmp':  return function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($file) : null;
    }
    return null;
}

/**
 * 按原格式输出
 */
function watermark_output_image($im, $mime, $file, $quality = 90) {
    switch ($mime) {
        case 'image/jpeg': return imagejpeg($im, $file, (int) $quality);
        case 'image/png':
            imagesavealpha($im, true);
            return imagepng($im, $file, 6);
        case 'image/gif':  return imagegif($im, $file);
        case 'image/webp': return function_exists('imagewebp') ? imagewebp($im, $file, (int) $quality) : false;
        case 'image/bmp':  return function_exists('imagebmp') ? imagebmp($im, $file) : false;
    }
    return false;
}

/**
 * 九宫格坐标
 * position: 1 左上 2 中上 3 右上 / 4 左中 5 居中 6 右中 / 7 左下 8 中下 9 右下
 */
function watermark_position($position, $sw, $sh, $dw, $dh, $ox = 0, $oy = 0) {
    $position = (int) $position;
    if ($position < 1 || $position > 9) $position = 9;

    $col = ($position - 1) % 3; // 0左 1中 2右
    $row = floor(($position - 1) / 3); // 0上 1中 2下

    switch ($col) {
        case 0:  $x = 10; break;
        case 1:  $x = ($dw - $sw) / 2; break;
        default: $x = $dw - $sw - 10; break;
    }
    switch ($row) {
        case 0:  $y = 10; break;
        case 1:  $y = ($dh - $sh) / 2; break;
        default: $y = $dh - $sh - 10; break;
    }
    return array((int) round($x + $ox), (int) round($y + $oy));
}

/**
 * 把水印层按透明度合并到目标图（保留 PNG 透明通道）
 */
function watermark_merge($dst, $src, $x, $y, $opacity) {
    $opacity = max(0, min(100, (int) $opacity));

    // imagecopymerge 对带 alpha 的 PNG 会丢失透明通道，
    // 这里用 imagecopy + 逐行 alpha 的通用做法：先把水印贴到临时真彩层并调透明度。
    $sw = imagesx($src);
    $sh = imagesy($src);

    $cut = imagecreatetruecolor($sw, $sh);
    imagealphablending($cut, false);
    imagesavealpha($cut, true);
    $transparent = imagecolorallocatealpha($cut, 0, 0, 0, 127);
    imagefill($cut, 0, 0, $transparent);

    imagealphablending($cut, true);
    imagecopy($cut, $dst, 0, 0, $x, $y, $sw, $sh);
    imagecopy($cut, $src, 0, 0, 0, 0, $sw, $sh);

    if ($opacity >= 100) {
        imagealphablending($dst, true);
        imagecopy($dst, $cut, $x, $y, 0, 0, $sw, $sh);
    } else {
        // 用 imagecopymerge 合并"原图底 + 水印"的 cut 与 dst 区域
        imagecopymerge($dst, $cut, $x, $y, 0, 0, $sw, $sh, $opacity);
    }
    imagedestroy($cut);
}

/**
 * 判断是否动态 GIF（动态图加水印会破坏帧）
 */
function watermark_is_animated_gif($file) {
    $content = @file_get_contents($file);
    if ($content === false || strlen($content) < 20) return false;
    return preg_match('/GIF8[79]a/', substr($content, 0, 6))
        && strpos($content, 'NETSCAPE2.0') !== false;
}

/**
 * 给单张图片加水印
 *
 * @param string $file 图片绝对路径
 * @param array|null $cfg 配置，null 读库
 * @param string|null $dest_file 输出路径；null 表示原地覆盖
 * @param bool $force 预览模式：忽略 enabled 开关与最小尺寸限制
 * @return bool 是否处理（跳过也返回 true；失败返回 false）
 */
function watermark_apply($file, $cfg = null, $dest_file = null, $force = false) {
    if ($cfg === null) $cfg = watermark_config();
    if (empty($cfg['enabled']) && !$force) return true;
    if (!is_file($file) || !function_exists('imagecreatetruecolor')) return false;

    $info = @getimagesize($file);
    if (!$info) return false;

    $w = $info[0];
    $h = $info[1];
    $mime = $info['mime'];

    // 小图跳过（预览模式不跳过，否则看不到效果）
    if (!$force && ($w <= (int) $cfg['min_width'] || $h <= (int) $cfg['min_height'])) return true;
    // 动态 GIF 跳过
    if ($mime === 'image/gif' && watermark_is_animated_gif($file)) return true;

    $dst = watermark_create_image($file, $mime);
    if (!$dst) return false;

    // 保留 PNG 透明
    if ($mime === 'image/png') {
        imagealphablending($dst, true);
        imagesavealpha($dst, true);
    }

    $ok = true;

    if ($cfg['type'] === 'image' && $cfg['image'] !== '') {
        // ===== 图片水印 =====
        $stamp_path = __DIR__ . '/../' . ltrim($cfg['image'], '/');
        $stamp_info = @getimagesize($stamp_path);
        if (!$stamp_info) {
            imagedestroy($dst);
            return false;
        }
        $stamp = watermark_create_image($stamp_path, $stamp_info['mime']);
        if ($stamp) {
            // 按目标宽度百分比缩放
            $target_w = max(20, (int) ($w * max(5, min(100, (int) $cfg['image_scale'])) / 100));
            $sw0 = imagesx($stamp);
            $sh0 = imagesy($stamp);
            $target_h = max(10, (int) ($sh0 * $target_w / $sw0));

            $watermark = imagecreatetruecolor($target_w, $target_h);
            imagealphablending($watermark, false);
            imagesavealpha($watermark, true);
            $transparent = imagecolorallocatealpha($watermark, 255, 255, 255, 127);
            imagefill($watermark, 0, 0, $transparent);
            imagecopyresampled($watermark, $stamp, 0, 0, 0, 0, $target_w, $target_h, $sw0, $sh0);

            list($x, $y) = watermark_position($cfg['position'], $target_w, $target_h, $w, $h, $cfg['offset_x'], $cfg['offset_y']);
            watermark_merge($dst, $watermark, $x, $y, $cfg['opacity']);

            imagedestroy($watermark);
            imagedestroy($stamp);
        }
    } else {
        // ===== 文字水印 =====
        $text = trim((string) $cfg['text']);
        if ($text === '') $text = get_seo_title();
        if ($text === '') $text = '50tu';

        $fonts = watermark_fonts();
        $font_file = $fonts[$cfg['font']] ?? reset($fonts);

        // 文字含中文但所选字体不含中文字形时（如 arial），自动改用系统中文字体
        if (preg_match('/[\x{4e00}-\x{9fff}]/u', $text) && !watermark_font_supports_cjk($font_file)) {
            foreach ($fonts as $name => $path) {
                if (watermark_font_supports_cjk($path)) {
                    $font_file = $path;
                    break;
                }
            }
        }

        if ($font_file && function_exists('imagettftext')) {
            $size = max(8, min(100, (int) $cfg['size']));
            $bbox = imagettfbbox($size, 0, $font_file, $text);
            $tw = abs($bbox[2] - $bbox[0]) + 8;
            $th = abs($bbox[1] - $bbox[7]) + 8;

            $layer = imagecreatetruecolor($tw, $th);
            imagealphablending($layer, false);
            imagesavealpha($layer, true);
            $transparent = imagecolorallocatealpha($layer, 255, 255, 255, 127);
            imagefill($layer, 0, 0, $transparent);
            imagealphablending($layer, true);

            list($r, $g, $b) = watermark_hex2rgb($cfg['color']);
            $color = imagecolorallocate($layer, $r, $g, $b);
            imagettftext($layer, $size, 0, 4, $th - 6, $color, $font_file, $text);

            list($x, $y) = watermark_position($cfg['position'], $tw, $th, $w, $h, $cfg['offset_x'], $cfg['offset_y']);
            watermark_merge($dst, $layer, $x, $y, $cfg['opacity']);

            imagedestroy($layer);
        }
    }

    $ok = watermark_output_image($dst, $mime, $dest_file ?: $file, $cfg['jpeg_quality']);
    imagedestroy($dst);
    return $ok;
}
