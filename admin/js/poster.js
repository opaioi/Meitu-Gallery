/* ============================================================
   poster.js — 广告管理交互（promotion 已在拦截黑名单，改名 poster）
   删除确认 + toggle 状态文字 + 防重复提交
   ============================================================ */
(function() {
    'use strict';

    var csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    document.querySelectorAll('img[data-hide-on-error]').forEach(function(img) {
        img.addEventListener('error', function() {
            img.style.display = 'none';
            if (img.parentElement) img.parentElement.classList.add('no-img');
        });
    });

    // 删除确认
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.row-del');
        if (!btn) return;
        e.preventDefault();
        var id = btn.getAttribute('data-id');
        if (!id) return;
        showConfirm({
            title: '确定删除？',
            msg: '确定删除这条广告？<br><br><strong>此操作不可恢复。</strong>',
            okText: '立即删除',
            cancelText: '取消',
            okType: 'danger',
            onOk: function(){
                var form = document.createElement('form');
                form.method = 'post';
                form.innerHTML = '<input name="_token" value="' + csrfToken + '">'
                    + '<input name="action" value="delete">'
                    + '<input name="id" value="' + id + '">';
                document.body.appendChild(form);
                form.submit();
            }
        });
    });

    // toggle 旁边文字跟随状态 + 列表内 toggle 自动提交
    document.querySelectorAll('.ad-form-wp .toggle-switch input[type="checkbox"]').forEach(function(cb) {
        cb.addEventListener('change', function() {
            var label = cb.parentElement.parentElement.querySelector('.toggle-label');
            if (label) label.textContent = cb.checked ? '已启用' : '已关闭';
        });
    });
    document.querySelectorAll('.inline-toggle-form input[type="checkbox"]').forEach(function(cb) {
        cb.addEventListener('change', function() { cb.form.submit(); });
    });

    // 防重复提交
    document.querySelectorAll('.ad-form-wp').forEach(function(form) {
        form.addEventListener('submit', function() {
            var btn = form.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;
            setTimeout(function() { if (btn) btn.disabled = false; }, 3000);
        });
    });

})();
