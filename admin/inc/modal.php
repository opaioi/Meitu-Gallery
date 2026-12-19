<?php
/**
 * 全局弹窗组件 —— 取代浏览器原生 confirm/alert
 * 在 sidebar.php 里自动 include 一次即可
 *   CSS 已由 layout.css @import modal.css 引入
 *   JS 本文件输出 modal.js 外链
 * 全局可用 showConfirm() / showAlert()
 */
if (basename($_SERVER['PHP_SELF']) === basename(__FILE__)) { exit; }
?>
<script src="js/modal.js"></script>
