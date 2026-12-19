/**
 * 登录页脚本
 * 点击验证码图片刷新（加时间戳绕过缓存）
 */
(function () {
    'use strict';

    var img = document.getElementById('loginCaptcha');
    if (!img) return;

    img.addEventListener('click', function () {
        img.src = 'captcha.php?t=' + Date.now();
    });
})();
