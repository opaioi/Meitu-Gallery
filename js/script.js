/**
 * 美图库 —— 全局脚本
 * —— 所有页面都会加载
 * —— 只放「工具函数」和「全局交互」，不放业务逻辑
 *
 * 包含：
 *   1. toggleFullscreen()   —— 全屏切换（灯箱按钮用）
 *   2. 返回顶部按钮         —— 滚动超过 300px 显示
 */

// ========== 1. 全屏切换（灯箱按钮事件委托） ==========
window.toggleFullscreen = function(e) {
    if (e) e.stopPropagation();
    var el = document.documentElement;
    try {
        if (!document.fullscreenElement && !document.webkitFullscreenElement && !document.mozFullScreenElement && !document.msFullscreenElement) {
            if (el.requestFullscreen) el.requestFullscreen();
            else if (el.webkitRequestFullscreen) el.webkitRequestFullscreen(Element.ALLOW_KEYBOARD_INPUT);
            else if (el.mozRequestFullScreen) el.mozRequestFullScreen();
            else if (el.msRequestFullscreen) el.msRequestFullscreen();
        } else {
            if (document.exitFullscreen) document.exitFullscreen();
            else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
            else if (document.mozCancelFullScreen) document.mozCancelFullScreen();
            else if (document.msExitFullscreen) document.msExitFullscreen();
        }
    } catch (err) { console.error('Fullscreen error:', err); }
};

// ========== 2. 返回顶部按钮 + 全屏按钮 ==========
(function() {
    'use strict';

    document.addEventListener('click', function(e) {
        var fullscreenBtn = e.target.closest('#btnFullscreen');
        if (fullscreenBtn) {
            e.preventDefault();
            window.toggleFullscreen(e);
        }
    });

    var btn = document.getElementById('backToTop');
    if (!btn) return;

    window.addEventListener('scroll', function() {
        if (window.pageYOffset > 300) btn.classList.add('visible');
        else btn.classList.remove('visible');
    });

    btn.addEventListener('click', function() {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

})();
