// media.js — 媒体库交互逻辑

(function(){
    // ========== 批量选择 ==========
    function updateBatch() {
        var checks = document.querySelectorAll('.media-check:checked');
        var checkedCount = document.getElementById('checkedCount');
        var batchDelBtn = document.getElementById('batchDelBtn');
        // 选中 > 0 → 启用按钮 + 高亮批量栏；否则禁用
        if (checks.length > 0) {
            if (batchDelBtn) batchDelBtn.disabled = false;
        } else {
            if (batchDelBtn) batchDelBtn.disabled = true;
        }
        if (checkedCount) checkedCount.textContent = checks.length;
    }

    // 单张 checkbox 变化
    document.addEventListener('change', function(e){
        if (e.target.classList.contains('media-check')) updateBatch();
    });

    // 全选/反选
    var selectAllBtn = document.getElementById('selectAllBtn');
    if (selectAllBtn) {
        selectAllBtn.addEventListener('click', function(){
            var all = document.querySelectorAll('.media-check');
            var anyUnchecked = Array.prototype.some.call(all, function(c){ return !c.checked; });
            all.forEach(function(c){ c.checked = anyUnchecked; });
            updateBatch();
        });
    }

    // ========== 单张删除（事件委托） ==========
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('[data-action="delete"]');
        if (!btn) return;
        e.preventDefault();
        var imgId = parseInt(btn.dataset.imgId) || 0;
        var path  = btn.dataset.path || '';
        var item  = btn.closest('.media-item');

        showConfirm({
            title: '删除这张图片？',
            msg: '<span style="color:#b32d2e;">删除后不可恢复</span>',
            okText: '删除',
            okType: 'danger',
            onOk: function(){
                btn.disabled = true;
                // 正确的后端入口是 upload.php，action=delete_image
                var body = 'action=delete_image';
                if (imgId) {
                    body += '&img_id=' + imgId;
                } else {
                    // 无 DB 记录的 tmp 文件
                    body = 'action=delete_tmp_file&img_url=' + encodeURIComponent(path);
                }
                fetch('upload.php',{
                    method:'POST',
                    headers:{'Content-Type':'application/x-www-form-urlencoded'},
                    credentials:'same-origin',
                    body: body
                })
                .then(function(r){ return r.json().catch(function(){ return {success:false, error:'响应格式错误'}; }); })
                .then(function(r){
                    if (r.success){
                        item.style.transition = 'opacity 0.25s';
                        item.style.opacity = '0';
                        setTimeout(function(){ item.remove(); updateBatch(); }, 250);
                    } else {
                        showAlert({title:'删除失败', msg: r.error || '未知错误'});
                        btn.disabled = false;
                    }
                })
                .catch(function(err){
                    showAlert({title:'网络错误', msg:'请稍后重试'});
                    btn.disabled = false;
                });
            }
        });
    });

    // ========== 批量删除 ==========
    var batchDelBtn = document.getElementById('batchDelBtn');
    if (batchDelBtn) {
        batchDelBtn.addEventListener('click', function(){
            var items = document.querySelectorAll('.media-item');
            var jobs = [];
            items.forEach(function(item){
                if (item.querySelector('.media-check').checked){
                    jobs.push({
                        id: parseInt(item.dataset.imgId) || 0,
                        path: item.dataset.path || ''
                    });
                }
            });
            if (!jobs.length) return;

            showConfirm({
                title: '批量删除 ' + jobs.length + ' 张图片',
                msg: '共 <b>' + jobs.length + '</b> 个文件将被删除<br><span style="color:#d32f2f;">此操作不可恢复</span>',
                okText: '批量删除',
                okType: 'danger',
                onOk: function(){
                    var payload = jobs.map(function(j){
                        return { id: j.id, path: j.path };
                    });

                    jobs.forEach(function(j){
                        var el = document.querySelector('.media-item[data-path="'+j.path.replace(/"/g,'\\"')+'"]');
                        if (el) el.style.opacity = '0.4';
                    });

                    fetch('upload.php',{
                        method:'POST',
                        headers:{'Content-Type':'application/json'},
                        credentials:'same-origin',
                        body: JSON.stringify({action:'batch_delete', items: payload})
                    })
                    .then(function(r){return r.json();})
                    .then(function(r){
                        if (r.success){
                            jobs.forEach(function(j){
                                var el = document.querySelector('.media-item[data-path="'+j.path.replace(/"/g,'\\"')+'"]');
                                if (el) el.remove();
                            });
                            updateBatch();
                            showAlert('已删除 ' + r.deleted + ' 张图片');
                        } else {
                            showAlert('批量删除失败');
                        }
                    })
                    .catch(function(){ showAlert('网络错误'); });
                }
            });
        });
    }

    // 初始化
    updateBatch();
})();
