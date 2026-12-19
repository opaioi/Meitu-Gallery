<?php
/**
 * 水印设置 —— 控制器
 *
 * 职责：登录校验、POST 处理（保存 / 上传水印图 / 预览）、准备视图数据。
 * 不写任何 HTML；视图在 admin/views/watermark.php。
 */

require_once __DIR__ . '/inc/admin-core.php';
require_once __DIR__ . '/../func/watermark.php';
admin_require_login();

$flash = '';
$error = '';

// ========== POST 处理 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $cfg = watermark_config();

        // 同表单可一并上传水印图片（先保存文件，再把路径写入配置）
        if (!empty($_FILES['watermark_image']['name']) && $_FILES['watermark_image']['error'] === UPLOAD_ERR_OK) {
            $up = $_FILES['watermark_image'];
            $ext = strtolower(pathinfo($up['name'], PATHINFO_EXTENSION));
            if (in_array($ext, array('png', 'jpg', 'jpeg', 'webp'), true)) {
                $dir = __DIR__ . '/../uploads/watermark';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $dest = $dir . '/logo.' . $ext;
                if (move_uploaded_file($up['tmp_name'], $dest)) {
                    $cfg['image'] = 'uploads/watermark/logo.' . $ext;
                } else {
                    $error = '水印图片保存失败，请检查 uploads 目录权限';
                }
            } else {
                $error = '水印图片仅支持 PNG / JPG / WebP';
            }
        }

        $cfg['enabled']      = (($_POST['enabled'] ?? '0') === '1') ? 1 : 0;
        $cfg['type']         = ($_POST['type'] ?? 'text') === 'image' ? 'image' : 'text';
        $cfg['text']         = trim($_POST['text'] ?? '');
        $cfg['font']         = basename($_POST['font'] ?? 'arial.ttf');
        $cfg['size']         = max(8, min(100, (int) ($_POST['size'] ?? 20)));
        $cfg['color']        = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['color'] ?? '') ? $_POST['color'] : '#ffffff';
        $cfg['opacity']      = max(0, min(100, (int) ($_POST['opacity'] ?? 80)));
        $cfg['position']     = max(1, min(9, (int) ($_POST['position'] ?? 9)));
        $cfg['offset_x']     = max(-500, min(500, (int) ($_POST['offset_x'] ?? 10)));
        $cfg['offset_y']     = max(-500, min(500, (int) ($_POST['offset_y'] ?? 10)));
        $cfg['min_width']    = max(0, min(5000, (int) ($_POST['min_width'] ?? 300)));
        $cfg['min_height']   = max(0, min(5000, (int) ($_POST['min_height'] ?? 300)));
        $cfg['jpeg_quality'] = max(30, min(100, (int) ($_POST['jpeg_quality'] ?? 90)));
        $cfg['image_scale']  = max(5, min(100, (int) ($_POST['image_scale'] ?? 20)));
        // 无新上传时保留原路径（hidden 仅作兜底，路径来自服务端配置）
        if (empty($_FILES['watermark_image']['name'])) {
            $cfg['image'] = $_POST['image_current'] ?? $cfg['image'];
        }

        if (!$error) {
            watermark_save_config($cfg);
            header('Location: watermark.php?saved=1');
            exit;
        }
    }

    if ($action === 'upload_image' && !empty($_FILES['watermark_image']['name'])) {
        $file = $_FILES['watermark_image'];
        if ($file['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (in_array($ext, array('png', 'jpg', 'jpeg', 'webp'), true)) {
                $dir = __DIR__ . '/../uploads/watermark';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $dest = $dir . '/logo.' . $ext;
                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    $cfg = watermark_config();
                    $cfg['image'] = 'uploads/watermark/logo.' . $ext;
                    watermark_save_config($cfg);
                    $flash = '水印图片已上传';
                } else {
                    $error = '图片保存失败，请检查 uploads 目录权限';
                }
            } else {
                $error = '仅支持 PNG / JPG / WebP；推荐使用透明底 PNG';
            }
        } else {
            $error = '上传失败，错误码 ' . (int) $file['error'];
        }
    }
}

if (isset($_GET['saved'])) {
    $flash = '水印设置已保存';
}

// ========== 准备视图数据 ==========
$config = watermark_config();
$fonts  = watermark_fonts();
$gd_ok  = function_exists('imagettftext');

admin_header(array('title' => '图片水印', 'slug' => 'extend', 'css' => array('watermark')));

// 视图所需变量：$config $fonts $gd_ok $flash $error
include __DIR__ . '/views/watermark.php';

admin_footer(array('js' => array('watermark')));
