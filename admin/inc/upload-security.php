<?php
/**
 * 上传文件安全校验辅助函数。
 *
 * 本文件只提供函数，不处理请求、不连接数据库，也不依赖用户原始文件名落盘。
 */

define('MEITU_UPLOAD_IMAGE_MAX_BYTES', 10 * 1024 * 1024);
define('MEITU_UPLOAD_IMAGE_MAX_FILES', 20);
define('MEITU_DOCX_TOTAL_MAX_BYTES', 50 * 1024 * 1024);
define('MEITU_DOCX_ENTRY_MAX_BYTES', 20 * 1024 * 1024);
define('MEITU_DOCX_MAX_ENTRIES', 2000);

/**
 * 允许的图片扩展名与真实类型映射。
 *
 * @return array
 */
function meitu_allowed_image_types() {
    $webp_type = defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : 18;

    return array(
        'jpg'  => array('mime' => 'image/jpeg', 'type' => IMAGETYPE_JPEG),
        'jpeg' => array('mime' => 'image/jpeg', 'type' => IMAGETYPE_JPEG),
        'png'  => array('mime' => 'image/png',  'type' => IMAGETYPE_PNG),
        'gif'  => array('mime' => 'image/gif',  'type' => IMAGETYPE_GIF),
        'webp' => array('mime' => 'image/webp', 'type' => $webp_type),
    );
}

/**
 * 校验图片内容、真实 MIME、图像类型及扩展名。
 *
 * @param string $source 文件路径；当 $is_data 为 true 时为图片二进制内容
 * @param string $ext    不含点的小写扩展名
 * @param bool   $is_data
 * @param int    $max_bytes
 * @return string 空字符串表示通过，否则为不含服务器路径的错误信息
 */
function meitu_validate_image($source, $ext, $is_data = false, $max_bytes = MEITU_UPLOAD_IMAGE_MAX_BYTES) {
    $allowed = meitu_allowed_image_types();
    if (!is_string($ext) || !isset($allowed[$ext])) {
        return '不支持的图片扩展名，仅允许 jpg、jpeg、png、gif、webp';
    }

    if ($is_data) {
        if (!is_string($source)) {
            return '无法读取图片内容';
        }
        $size = strlen($source);
        $data = $source;
    } else {
        if (!is_string($source) || !is_file($source) || !is_readable($source)) {
            return '无法读取上传图片';
        }
        clearstatcache(true, $source);
        $size = @filesize($source);
        if ($size === false) {
            return '无法读取上传图片';
        }
    }

    if ($size <= 0) {
        return '图片内容为空';
    }
    if ($size > $max_bytes) {
        return '图片过大，单张图片最大允许 ' . floor($max_bytes / 1024 / 1024) . 'MB';
    }

    if (!$is_data) {
        $data = @file_get_contents($source, false, null, 0, $max_bytes + 1);
        if (!is_string($data)) {
            return '无法读取上传图片';
        }
        if (strlen($data) > $max_bytes) {
            return '图片过大，单张图片最大允许 ' . floor($max_bytes / 1024 / 1024) . 'MB';
        }
    }

    // 图片安全校验：只拦截真正的脚本执行 payload。
    // 三重防线：
    //   1) PHP 危险函数调用 + (   — 二进制里不可能偶然命中
    //   2) <script language=php   — 显式 PHP 脚本标签
    //   3) ASP 真正的 payload     — 只拦 eval( / execute( / response. / request( 等
    //      注意：不再匹配单独的 <% @ / <% = 碎片，因为 JPEG 压缩里 <% 两字节
    //      很常见，加上 @ 或 = 更容易撞上；真正的 ASP WebShell 一定带函数/对象调用。
    //
    // 合法 EXIF/XMP 里的 XML 处理指令不会被这些正则命中。
    $danger = '(?:eval|assert|system|exec|shell_exec|passthru|popen|proc_open|'
        . 'base64_decode|gzinflate|gzuncompress|str_rot13|call_user_func|call_user_func_array|'
        . 'require|require_once|include|include_once|'
        . 'move_uploaded_file|file_put_contents|file_get_contents|unlink|fopen|fwrite|'
        . 'stream_socket_client|fsockopen|curl_exec|preg_replace|create_function|'
        . 'die|exit)';

    $re_php_danger = '#<\?php\s+' . $danger . '\s*\(#i';
    $re_eq_danger  = '#<\?=\s*' . $danger . '\s*\(#i';
    $re_script_php = '/<script\b[^>]*\blanguage\s*=\s*([\'"]?)php\b/i';
    // ASP 只拦真正的 payload：<% 后必须跟危险函数/对象调用
    // 攻击向量形如：<% eval request('x') %> / <% Response.Write(...) %>
    // 这样不会误伤 JPEG 里偶然出现的 <%@ 碎片（ASP.NET 页面指令）
    $re_asp        = '/<%\s*(?:eval\s*\(|execute\s*\(|response\.|request\s*\(|server\.|application\.|session\.|impersonate|createobject|wscript\.)/i';

    if (preg_match($re_php_danger, $data, $m)) {
        error_log('[img-validate] HIT PHP+danger: ' . bin2hex(substr($data, strpos($data, $m[0]) - 3, strlen($m[0]) + 8)));
        return '图片中包含不允许的脚本代码';
    }
    if (preg_match($re_eq_danger, $data, $m)) {
        error_log('[img-validate] HIT <?=+danger: ' . bin2hex(substr($data, strpos($data, $m[0]) - 3, strlen($m[0]) + 8)));
        return '图片中包含不允许的脚本代码';
    }
    if (preg_match($re_script_php, $data, $m)) {
        error_log('[img-validate] HIT script-language=php: ' . bin2hex(substr($data, strpos($data, $m[0]) - 3, strlen($m[0]) + 8)));
        return '图片中包含不允许的脚本代码';
    }
    if (preg_match($re_asp, $data, $m)) {
        $pos = strpos($data, $m[0]);
        $ctx = substr($data, max(0,$pos-3), strlen($m[0])+8);
        error_log('[img-validate] HIT ASP payload: ' . bin2hex($ctx));
        return '图片中包含不允许的脚本代码';
    }

    if (!class_exists('finfo')) {
        return '服务器未启用 fileinfo 扩展，无法校验图片';
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detected_mime = $is_data ? @$finfo->buffer($data) : @$finfo->file($source);
    if (!is_string($detected_mime) || $detected_mime === '') {
        return '无法识别图片真实类型';
    }

    $image_info = $is_data ? @getimagesizefromstring($data) : @getimagesize($source);
    if (!is_array($image_info)
        || empty($image_info[0])
        || empty($image_info[1])
        || !isset($image_info[2], $image_info['mime'])) {
        return '文件不是有效图片或图片已损坏';
    }

    $expected = $allowed[$ext];
    if ($detected_mime !== $expected['mime']
        || $image_info['mime'] !== $expected['mime']
        || (int) $image_info[2] !== (int) $expected['type']) {
        return '图片真实类型与扩展名不一致，或图片格式不受支持';
    }

    return '';
}

/**
 * 生成不存在的随机图片路径，不使用用户原始文件名。
 *
 * @param string $dir
 * @param string $ext
 * @return string|false
 */
function meitu_random_image_path($dir, $ext) {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        try {
            $name = bin2hex(random_bytes(16)) . '.' . $ext;
        } catch (Exception $e) {
            return false;
        }
        $path = rtrim($dir, '/\\') . '/' . $name;
        if (!file_exists($path)) {
            return $path;
        }
    }
    return false;
}

/**
 * 检查 DOCX 内的条目路径及可执行脚本名称。
 *
 * @param string $entry
 * @return string 空字符串表示通过
 */
function meitu_docx_entry_error($entry) {
    if (!is_string($entry) || $entry === '') {
        return 'docx 包含无效的条目名称';
    }

    // 控制字符、空字节、反斜杠、任意两级点路径及编码后的穿越字符均拒绝。
    if (preg_match('/[\x00-\x1F\x7F]/', $entry)
        || strpos($entry, '\\') !== false
        || strpos($entry, '..') !== false
        || strpos($entry, ':') !== false
        || preg_match('#(?:^|/)\.\.?/$#', $entry)
        || preg_match('#(?:^|/)\.(?:[ /]|$)#', $entry)
        || preg_match('/%(?:2e|2f|5c)/i', $entry)) {
        return 'docx 包含非法路径';
    }

    if ($entry[0] === '/' || preg_match('#^[A-Za-z][A-Za-z0-9+.-]*:#', $entry)) {
        return 'docx 包含绝对路径';
    }

    // Windows 会忽略路径组件末尾的点/空格，不能允许其绕过危险扩展名判断。
    foreach (explode('/', $entry) as $part) {
        if ($part !== '' && (substr($part, -1) === '.' || substr($part, -1) === ' ')) {
            return 'docx 包含非法路径';
        }
    }

    if (preg_match('#(?:^|/)(?:\.htaccess|\.user\.ini|web\.config)(?:/|$)#i', $entry)
        || preg_match('#(?:^|/)vbaProject\.bin$#i', $entry)
        || preg_match('#\.(?:php\d*|phtml|pht|phar|cgi|pl|py|pyc|rb|sh|bash|bat|cmd|com|exe|dll|so|js|jse|wsf|wsh|vbs|vbe|ps1|psm1|asp|aspx|asa|cer|jsp|jspx|cfm|jar|msi|scr|hta|lnk|reg|htm|html|shtml|xhtml|svg|svgz)(?:\.|/|$)#i', $entry)) {
        return 'docx 包含不允许的可执行脚本或活动内容条目';
    }

    return '';
}

/**
 * 仅允许读取 word/media 根目录下的常见图片。
 *
 * @param string $entry
 * @return string|null 小写扩展名；非媒体图片返回 null
 */
function meitu_docx_media_extension($entry) {
    if (preg_match('#^word/media/[^/]+\.(jpg|jpeg|png|gif|webp)$#i', $entry, $matches)) {
        return strtolower($matches[1]);
    }
    return null;
}

/**
 * 关闭 ZIP 并清理本次请求刚创建的文件。
 *
 * @param ZipArchive $zip
 * @param array      $created_paths
 * @param string     $message
 * @return array
 */
function meitu_docx_abort($zip, $created_paths, $message, $debug = array()) {
    if ($zip instanceof ZipArchive) {
        @$zip->close();
    }
    foreach ($created_paths as $path) {
        if (is_string($path) && is_file($path)) {
            @unlink($path);
        }
    }
    return array('success' => false, 'error' => $message, 'debug' => $debug);
}

/**
 * 校验并提取 DOCX 中的 word/media 图片。
 *
 * 不会把 ZIP 条目直接解压到磁盘；只有通过校验的图片会以随机文件名写入 $dest_dir。
 *
 * @param string $tmp_path 上传的 docx 临时路径
 * @param string $dest_dir uploads/tmp 绝对目录
 * @return array success=true 时包含 names（仅文件名）；失败时包含安全 error
 */
function meitu_process_docx_images($tmp_path, $dest_dir) {
    if (!class_exists('ZipArchive')) {
        return array('success' => false, 'error' => '服务器未启用 ZipArchive');
    }
    if (!is_string($tmp_path) || !is_file($tmp_path)) {
        return array('success' => false, 'error' => '无法读取上传的 docx 文件');
    }

    $zip = new ZipArchive();
    if (@$zip->open($tmp_path) !== true) {
        return array('success' => false, 'error' => '无法打开 docx 文件（可能已损坏）');
    }

    $num_files = (int) $zip->numFiles;
    if ($num_files > MEITU_DOCX_MAX_ENTRIES) {
        return meitu_docx_abort($zip, array(), 'docx 内文件过多，最多允许 ' . MEITU_DOCX_MAX_ENTRIES . ' 个条目');
    }

    $entries = array();
    $media_count = 0;
    $total_size = 0;

    // 第一遍：在读取/写出任何内容前，检查全部条目和声明尺寸。
    for ($i = 0; $i < $num_files; $i++) {
        $entry = @$zip->getNameIndex($i);
        $entry_error = meitu_docx_entry_error($entry);
        if ($entry_error !== '') {
            return meitu_docx_abort($zip, array(), $entry_error);
        }

        $stat = @$zip->statIndex($i);
        if (!is_array($stat) || !array_key_exists('size', $stat) || !is_numeric($stat['size'])) {
            return meitu_docx_abort($zip, array(), '无法读取 docx 条目信息');
        }

        $size = $stat['size'];
        if ($size < 0 || $size > MEITU_DOCX_ENTRY_MAX_BYTES) {
            return meitu_docx_abort($zip, array(), 'docx 内单文件过大，解压后每个文件不能超过 20MB');
        }
        $size = (int) $size;

        if ($size > MEITU_DOCX_TOTAL_MAX_BYTES - $total_size) {
            return meitu_docx_abort($zip, array(), 'docx 解压后总大小超过 50MB');
        }
        $total_size += $size;

        $media_ext = meitu_docx_media_extension($entry);
        if ($media_ext !== null) {
            $media_count++;
        }

        $entries[$i] = array(
            'size'      => $size,
            'is_dir'    => substr($entry, -1) === '/',
            'media_ext' => $media_ext,
        );
    }

    if ($media_count === 0) {
        return meitu_docx_abort($zip, array(), '文档里没有找到图片');
    }

    if (!is_dir($dest_dir) && !@mkdir($dest_dir, 0755, true)) {
        return meitu_docx_abort($zip, array(), '临时上传目录不可写');
    }

    $created_paths = array();
    $names = array();
    $actual_media_total = 0;

    // 第二遍：只读取 word/media 图片；按索引限长读取并核对实际字节数。
    foreach ($entries as $i => $meta) {
        $ext = $meta['media_ext'];
        if ($ext === null) {
            continue;
        }

        // 重新获取当前条目路径，供 abort debug 用
        $cur_entry = @$zip->getNameIndex($i);
        $size = $meta['size'];
        if ($size === 0) {
            $data = '';
        } else {
            $data = @$zip->getFromIndex($i, $size + 1);
            if (!is_string($data)) {
                return meitu_docx_abort($zip, $created_paths, '无法读取 Word 中的图片（文件可能已损坏或加密）', array('entry' => $cur_entry));
            }
        }

        $length = strlen($data);
        if ($length !== $size) {
            return meitu_docx_abort($zip, $created_paths, 'docx 图片实际内容与大小信息不一致', array('entry' => $cur_entry, 'bytes_declared' => $size, 'bytes_read' => $length));
        }

        $actual_media_total += $length;
        if ($actual_media_total > MEITU_DOCX_TOTAL_MAX_BYTES) {
            return meitu_docx_abort($zip, $created_paths, 'docx 图片总大小超过 50MB', array('entry' => $cur_entry));
        }

        $image_error = meitu_validate_image($data, $ext, true, MEITU_DOCX_ENTRY_MAX_BYTES);
        if ($image_error !== '') {
            $debug_mime = null;
            if (class_exists('finfo')) {
                $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo !== false) {
                    $debug_mime = @finfo_buffer($finfo, $data);
                    finfo_close($finfo);
                }
            }
            return meitu_docx_abort($zip, $created_paths, 'Word 文档中包含无效或不安全的图片，已拒绝导入', array(
                'entry'    => $cur_entry,
                'ext'      => $ext,
                'bytes'    => $size,
                'validate' => $image_error,
                'mime'     => $debug_mime,
            ));
        }

        $path = meitu_random_image_path($dest_dir, $ext);
        if ($path === false) {
            return meitu_docx_abort($zip, $created_paths, '无法生成安全的图片文件名', array('entry' => $cur_entry));
        }

        $written = @file_put_contents($path, $data, LOCK_EX);
        if ($written === false || $written !== $length) {
            if (is_file($path)) {
                @unlink($path);
            }
            return meitu_docx_abort($zip, $created_paths, '图片保存失败，请稍后重试');
        }

        $created_paths[] = $path;
        $names[] = basename($path);
    }

    @$zip->close();

    if (empty($names)) {
        foreach ($created_paths as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        return array('success' => false, 'error' => '文档里没有找到图片');
    }

    return array('success' => true, 'names' => $names);
}
