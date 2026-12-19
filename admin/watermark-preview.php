<?php
/**
 * 水印实时预览接口
 *
 * POST（已登录 + CSRF）：接收与设置表单相同的参数，
 * 在 admin/watermark/preview.jpg 副本上生成水印并直接输出图片。
 * GET：直接透传预览底图，供页面初始渲染。
 * 不修改任何已有图片，也不保存配置。
 */

require_once __DIR__ . '/inc/admin-core.php';
require_once __DIR__ . '/../func/watermark.php';
admin_require_login();

// GET 请求：直接透传预览底图（页面初始渲染时用于展示底图）
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $source = __DIR__ . '/watermark/preview.jpg';
    if (!is_file($source)) {
        http_response_code(404);
        exit('底图不存在');
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Content-Length: ' . filesize($source));
    readfile($source);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

// 支持 application/json（fetch）和普通表单
$input = $_POST;
$ctype = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($ctype, 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw, true);
    if (is_array($json)) $input = $json;
    // JSON 请求的 CSRF 由 admin-core 从 X-CSRF-Token 头校验
}

$base = watermark_config();

// 只用本次预览提交的字段覆盖，缺省沿用已保存配置
$cfg = $base;
if (isset($input['type']))         $cfg['type'] = $input['type'] === 'image' ? 'image' : 'text';
if (isset($input['text']))         $cfg['text'] = trim((string) $input['text']);
if (isset($input['font']))         $cfg['font'] = basename((string) $input['font']);
if (isset($input['size']))         $cfg['size'] = max(8, min(100, (int) $input['size']));
if (isset($input['color']))        $cfg['color'] = preg_match('/^#[0-9a-fA-F]{6}$/', $input['color']) ? $input['color'] : '#ffffff';
if (isset($input['opacity']))      $cfg['opacity'] = max(0, min(100, (int) $input['opacity']));
if (isset($input['position']))     $cfg['position'] = max(1, min(9, (int) $input['position']));
if (isset($input['offset_x']))     $cfg['offset_x'] = max(-500, min(500, (int) $input['offset_x']));
if (isset($input['offset_y']))     $cfg['offset_y'] = max(-500, min(500, (int) $input['offset_y']));
if (isset($input['image_scale']))  $cfg['image_scale'] = max(5, min(100, (int) $input['image_scale']));
$cfg['enabled'] = 1; // 预览始终强制有水印

// 固定使用 admin/watermark/preview.jpg 作为预览底图
$source = __DIR__ . '/watermark/preview.jpg';

// 输出到临时文件，避免并发预览互相覆盖
$tmp_out = sys_get_temp_dir() . '/wm_preview_' . session_id() . '.jpg';
$ok = watermark_apply($source, $cfg, $tmp_out, true);

if (!$ok || !is_file($tmp_out)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('success' => false, 'error' => '预览生成失败，请检查 GD/字体'));
    exit;
}

header('Content-Type: image/jpeg');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Content-Length: ' . filesize($tmp_out));
readfile($tmp_out);
@unlink($tmp_out);
exit;
