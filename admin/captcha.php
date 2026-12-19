<?php
/**
 * 登录验证码图片
 *
 * 用法：<img src="captcha.php" data-captcha-img>
 * 每次请求都会生成新的 4 位数字，答案存入 $_SESSION['login_captcha']。
 * 校验：captcha_verify($input) —— 一次性，校验后立即作废。
 *
 * 依赖 GD 扩展；若未启用 GD，login.php 会自动隐藏验证码并放行。
 */

require_once __DIR__ . '/inc/admin-core.php';

/**
 * GD 是否可用
 */
function captcha_available() {
    return function_exists('imagecreatetruecolor') && function_exists('imagepng');
}

/**
 * 验证码开关（基本设置 → 后台安全）
 * 旧库没有该 key 时默认开启。
 */
function captcha_enabled() {
    $val = my_option('admin_login_captcha', '1');
    return $val !== '0';
}

/**
 * 校验用户输入（不区分大小写，纯数字）
 * 通过/失败都会作废当前验证码，防止暴力重试同一个码。
 *
 * @param string $input
 * @return bool
 */
function captcha_verify($input) {
    $known = $_SESSION['login_captcha'] ?? '';
    unset($_SESSION['login_captcha']);

    if ($known === '' || $input === '') return false;
    return hash_equals((string) $known, trim((string) $input));
}

// ========== 图片输出入口 ==========
if (basename($_SERVER['PHP_SELF']) === 'captcha.php') {
    if (!captcha_available()) {
        http_response_code(404);
        exit;
    }

    // 4 位数字（允许前导 0）
    $code = '';
    for ($i = 0; $i < 4; $i++) {
        $code .= (string) random_int(0, 9);
    }
    $_SESSION['login_captcha'] = $code;

    $width  = 120;
    $height = 40;
    $img = imagecreatetruecolor($width, $height);

    // 背景：浅灰蓝（与后台登录页协调）
    $bg = imagecolorallocate($img, 246, 247, 247);
    imagefilledrectangle($img, 0, 0, $width, $height, $bg);

    // 干扰点
    for ($i = 0; $i < 80; $i++) {
        $dot = imagecolorallocate($img, mt_rand(190, 225), mt_rand(195, 230), mt_rand(205, 235));
        imagesetpixel($img, mt_rand(0, $width - 1), mt_rand(0, $height - 1), $dot);
    }

    // 干扰线（淡色，不影响识别）
    for ($i = 0; $i < 3; $i++) {
        $line = imagecolorallocate($img, mt_rand(180, 215), mt_rand(185, 220), mt_rand(200, 230));
        imageline($img, mt_rand(0, $width / 2), mt_rand(0, $height), mt_rand($width / 2, $width), mt_rand(0, $height), $line);
    }

    // 4 位字符：深色 + 轻微随机偏移，使用内置字体（无需 TTF 文件）
    for ($i = 0; $i < 4; $i++) {
        $fg = imagecolorallocate($img, mt_rand(30, 70), mt_rand(45, 90), mt_rand(120, 190));
        $x = 16 + $i * 25 + mt_rand(-2, 2);
        $y = 11 + mt_rand(-2, 4);
        imagestring($img, 5, $x, $y, $code[$i], $fg);
    }

    // 禁止缓存，确保点击刷新拿到新图
    header('Content-Type: image/png');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    imagepng($img);
    imagedestroy($img);
    exit;
}
