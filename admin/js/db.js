/**
 * 数据库页交互
 * 重置数据库：自定义确认弹窗，确认后提交 #reset-form
 */
(function () {
    'use strict';

    document.addEventListener('click', function (e) {
        if (e.target.id !== 'reset-btn') return;

        showConfirm({
            title: '确定重置数据库？',
            msg: '将清空所有表的全部数据，自增 ID 归零！<br><br><strong>此操作不可撤销！</strong>',
            okText: '我知道了，立即重置',
            cancelText: '取消',
            okType: 'danger',
            emoji: '⚠️',
            onOk: function () {
                var form = document.getElementById('reset-form');
                if (form) form.submit();
            }
        });
    });
})();
