/* ============================================================
   admin/js/modal.js — 全局弹窗（取代浏览器 confirm/alert）
   两个全局函数：showConfirm() / showAlert()
   ============================================================ */

/**
 * 确认弹窗
 * showConfirm({title, msg, okText, cancelText, okType, emoji, onOk, onCancel})
 *   okType: 'danger'(红) / 'primary'(蓝) / 'success'(绿)
 */
function showConfirm(opts) {
    var overlay = document.createElement('div');
    overlay.className = 'site-modal-overlay';

    var emoji     = opts.emoji || (opts.okType === 'danger' ? '⚠️' : '💬');
    var title     = opts.title || '确认';
    var msg       = opts.msg || '';
    var okText    = opts.okText || '确定';
    var cancelText= opts.cancelText || '取消';
    var okType    = opts.okType || 'danger';

    overlay.innerHTML =
        '<div class="site-modal">' +
            '<div class="site-modal-header">' +
                '<div class="emoji">' + emoji + '</div>' +
                '<h3 class="site-modal-title">' + title + '</h3>' +
            '</div>' +
            '<div class="site-modal-body">' + msg + '</div>' +
            '<div class="site-modal-footer">' +
                '<button type="button" class="site-modal-btn-cancel" data-modal="cancel">' + cancelText + '</button>' +
                '<button type="button" class="site-modal-btn-confirm ' + okType + '" data-modal="ok">' + okText + '</button>' +
            '</div>' +
        '</div>';

    document.body.appendChild(overlay);

    function close() { overlay.style.opacity = '0'; setTimeout(function(){ overlay.remove(); }, 150); }

    overlay.addEventListener('click', function(e){
        if (e.target === overlay) { close(); if (opts.onCancel) opts.onCancel(); return; }
        var target = e.target.closest ? e.target.closest('[data-modal]') : null;
        if (!target) return;
        close();
        if (target.getAttribute('data-modal') === 'ok') { if (opts.onOk) opts.onOk(); }
        else { if (opts.onCancel) opts.onCancel(); }
    });

    return overlay;
}

/**
 * 提示弹窗（单按钮）
 * showAlert({title, msg, okText, okType, emoji, onOk})
 *   或 showAlert('提示文字') —— 简化写法
 */
function showAlert(opts) {
    // 兼容旧写法：直接传字符串
    if (typeof opts === 'string') {
        opts = { title: '提示', msg: opts };
    }

    var overlay = document.createElement('div');
    overlay.className = 'site-modal-overlay';

    var emoji  = opts.emoji || '💡';
    var title  = opts.title || '提示';
    var msg    = opts.msg || '';
    var okText = opts.okText || '知道了';
    var okType = opts.okType || 'primary';

    overlay.innerHTML =
        '<div class="site-modal">' +
            '<div class="site-modal-header">' +
                '<div class="emoji">' + emoji + '</div>' +
                '<h3 class="site-modal-title">' + title + '</h3>' +
            '</div>' +
            '<div class="site-modal-body">' + msg + '</div>' +
            '<div class="site-modal-footer">' +
                '<button type="button" class="site-modal-btn-confirm ' + okType + '" data-modal="ok">' + okText + '</button>' +
            '</div>' +
        '</div>';

    document.body.appendChild(overlay);

    function close() { overlay.style.opacity = '0'; setTimeout(function(){ overlay.remove(); }, 150); }

    overlay.addEventListener('click', function(e){
        if (e.target === overlay) { close(); return; }
        if (e.target.getAttribute('data-modal') === 'ok') { close(); if (opts.onOk) opts.onOk(); }
    });

    return overlay;
}
