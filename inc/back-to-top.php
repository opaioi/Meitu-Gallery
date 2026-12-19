<?php
/**
 * 公共组件：回到顶部按钮
 * —— 三个页面（index / list / detail）都 include 这一段
 * —— 由 js/script.js 统一负责显隐和点击
 */
require_once __DIR__ . '/_guard.php';
?>
<button class="back-to-top" id="backToTop" title="回到顶部">
    <i class="iconfont icon-top"></i>
</button>
