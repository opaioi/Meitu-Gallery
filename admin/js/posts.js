/**
 * 所有文章 posts 页面交互
 * 依赖：showConfirm（modal.php 提供）
 */
(function() {
    // ============ 批量栏 + 全选 ============
    var selectAll = document.getElementById('selectAll');
    var rowChecks = document.querySelectorAll('.row-check');
    var batchBar = document.getElementById('batchBar');
    var checkedCountEl = document.getElementById('checkedCount');
    var batchDelBtn = document.getElementById('batchDelBtn');
    var batchSelectAllBtn = document.getElementById('batchSelectAllBtn');

    function updateBatchBar() {
        var checked = document.querySelectorAll('.row-check:checked');
        var n = checked.length;
        checkedCountEl.textContent = n;
        batchDelBtn.disabled = n === 0;
        selectAll.checked = n === rowChecks.length && rowChecks.length > 0;
        selectAll.indeterminate = n > 0 && n < rowChecks.length;
    }

    // 表头全选 checkbox
    if (selectAll) {
        selectAll.onchange = function() {
            rowChecks.forEach(function(c) { c.checked = selectAll.checked; });
            updateBatchBar();
        };
    }

    // 每行 checkbox
    rowChecks.forEach(function(c) {
        c.onchange = updateBatchBar;
    });

    // 批量栏全选/反选按钮
    if (batchSelectAllBtn) {
        batchSelectAllBtn.onclick = function() {
            var allChecked = Array.from(rowChecks).every(function(c) { return c.checked; });
            rowChecks.forEach(function(c) { c.checked = !allChecked; });
            updateBatchBar();
        };
    }

    // 初始化
    updateBatchBar();

    // ============ 批量删除 ============
    var batchDel = document.getElementById('batchDelBtn');
    if (batchDel) {
        batchDel.onclick = function() {
            var ids = [];
            rowChecks.forEach(function(c) { if (c.checked) ids.push(parseInt(c.value)); });
            if (ids.length === 0) return;

            var totalImg = 0;
            rowChecks.forEach(function(c) {
                if (c.checked) {
                    var imgEl = c.closest('tr').querySelector('.img-count');
                    totalImg += parseInt(imgEl ? imgEl.textContent : 0) || 0;
                }
            });

            showConfirm({
                title: '批量删除 ' + ids.length + ' 篇',
                msg: '选中 <span class="count">' + ids.length + '</span> 篇文章，共 <span class="count">' + totalImg + '</span> 张图片<br><span style="color:#b32d2e;">磁盘文件将一起删除，不可恢复</span>',
                okText: '批量删除',
                okType: 'danger',
                onOk: function(){ doDelete(ids); }
            });
        };
    }

    // ============ 单篇删除（事件委托） ============
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.row-del-btn');
        if (!btn) return;
        e.preventDefault();
        var id = parseInt(btn.dataset.id) || 0;
        if (!id) return;
        var row = btn.closest('tr');
        var title = row.querySelector('td a').textContent.trim();
        var imgCount = parseInt(row.querySelector('.img-count').textContent) || 0;
        var statusEl = row.querySelector('.status-badge');
        var status = statusEl ? statusEl.textContent.trim() : '';

        var msg = '文章：<strong>《' + title + '》</strong><br>状态：<span class="' + (status.indexOf('已发布') >= 0 ? 'status-published' : 'status-draft') + '">' + status + '</span><br>图片：<span class="count">' + imgCount + '</span> 张';
        if (imgCount > 0) msg += '<br><span style="color:#b32d2e;">磁盘文件将一起删除，不可恢复</span>';
        else msg += '<br><span style="color:#646970;">该文章没有关联图片</span>';

        showConfirm({
            title: '确认删除',
            msg: msg,
            okText: '确认删除',
            okType: 'danger',
            onOk: function(){ doDelete([id], row); }
        });
    });

    // ============ 每页数量下拉（自动提交） ============
    var perPageSelect = document.querySelector('.per-page-form select');
    if (perPageSelect) {
        perPageSelect.addEventListener('change', function() {
            this.form.submit();
        });
    }

    // ============ AJAX 删除 ============
    function doDelete(ids) {
        var done = 0;
        var total = ids.length;

        function deleteOne(id, onDone) {
            fetch('upload.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ action: 'delete_post', post_id: id })
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var r = document.querySelector('tr[data-id="' + id + '"]');
                if (r) {
                    r.style.transition = 'opacity 0.25s';
                    r.style.opacity = '0';
                    setTimeout(function() { r.remove(); updateBatchBar(); }, 250);
                }
                done++;
                onDone();
            })
            .catch(function() { done++; onDone(); });
        }

        function run(i) {
            if (i >= total) return;
            deleteOne(ids[i], function() { run(i + 1); });
        }
        run(0);
    }

    // 暴露给 onclick="deletePost(123, this)" 使用
    window.deletePost = function(id, btn) {
        var row = btn.closest('tr');
        var title = row.querySelector('td a').textContent.trim();
        var imgCount = parseInt(row.querySelector('.img-count').textContent) || 0;
        var statusEl = row.querySelector('.status-badge');
        var status = statusEl ? statusEl.textContent.trim() : '';

        var msg = '文章：<strong>《' + title + '》</strong><br>状态：<span class="' + (status.indexOf('已发布') >= 0 ? 'status-published' : 'status-draft') + '">' + status + '</span><br>图片：<span class="count">' + imgCount + '</span> 张';
        if (imgCount > 0) msg += '<br><span style="color:#c62828;">磁盘文件将一起删除，不可恢复</span>';
        else msg += '<br><span style="color:#888;">该文章没有关联图片</span>';

        showConfirm({
            title: '确认删除',
            msg: msg,
            okText: '确认删除',
            okType: 'danger',
            onOk: function(){ doDelete([id], row); }
        });
    };
})();
