/**
 * admin/js/user.js — 用户管理页专属
 * 1. 密码强度提示（动态更新 hint）
 */
(function() {
    var pwd = document.getElementById('new-password');
    if (!pwd) return;

    var desc = pwd.parentElement.querySelector('.description');
    if (!desc) return;

    function rate(p) {
        var s = 0;
        if (p.length >= 6) s++;
        if (p.length >= 10) s++;
        if (/[a-z]/.test(p) && /[A-Z]/.test(p)) s++;
        if (/\d/.test(p)) s++;
        if (/[^a-zA-Z0-9]/.test(p)) s++;
        return s; // 0-5
    }

    pwd.addEventListener('input', function() {
        var p = pwd.value;
        if (!p) {
            desc.textContent = '建议使用字母、数字混合，避免过于简单';
            desc.style.color = '';
            return;
        }
        var r = rate(p);
        var tips = [
            '太短了，至少 6 位',
            '弱 — 建议再复杂些',
            '中等 — 还不错',
            '较强',
            '强',
            '非常强'
        ];
        var colors = ['#b32d2e', '#b32d2e', '#dba617', '#2271b1', '#00a32a', '#00a32a'];
        desc.textContent = tips[r];
        desc.style.color = colors[r];
    });
})();
