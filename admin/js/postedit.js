/**
 * 写文章 postedit 页面交互（去掉连字符，单词化）
 * 依赖：showConfirm（modal.php）
 * PHP 注入的配置统一从 .post-editor 的 data-* 读取
 */
(function() {
    'use strict';

    var editor = document.querySelector('.post-editor');
    var editPostId = editor ? parseInt(editor.getAttribute('data-edit-id') || '0', 10) : 0;
    var wasPublished = !!(editor && editor.getAttribute('data-was-published') === '1');
    var root = editor ? (editor.getAttribute('data-root') || '../') : '../';
    var dbImageCount = editor ? parseInt(editor.getAttribute('data-db-image-count') || '0', 10) : 0;

    var pendingTmpFiles = [];

    function fadeRemove(el) { el.style.opacity = '0'; setTimeout(function() { el.remove(); }, 200); }
    function refreshCount() {
        var el = document.getElementById('imageCount');
        if (el) el.textContent = pendingTmpFiles.length + dbImageCount;
    }
    function showGrid() {
        var eh = document.getElementById('emptyHint');
        var grid = document.getElementById('imageGrid');
        if (eh) eh.style.display = 'none';
        if (grid) grid.style.display = 'block';
    }

    function makeTmpGridItem(file) {
        showGrid();
        var div = document.createElement('div');
        div.className = 'image-grid-item is-tmp';
        div.innerHTML = '<img src="' + root + file.url + '" alt="">' +
            '<div class="hover-actions">' +
                '<button type="button" data-tmp-url="' + file.url + '" title="删除"><i class="iconfont icon-trash"></i></button>' +
            '</div>';
        return div;
    }

    var grid = document.getElementById('imageGrid');
    if (grid) {
        grid.addEventListener('click', function(e) {
            var btn = e.target.closest('button[data-action="delete"], button[data-tmp-url]');
            if (!btn) return;
            e.stopPropagation();
            var item = btn.closest('.image-grid-item');
            var imgId = item.getAttribute('data-img-id');
            if (imgId) {
                showConfirm({
                    title: '确认删除',
                    msg: '确定删除这张图片？<br>此操作不可恢复',
                    okText: '删除',
                    okType: 'danger',
                    onOk: function() {
                        btn.disabled = true;
                        fetch('upload.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            credentials: 'same-origin',
                            body: JSON.stringify({ action: 'delete_image', img_id: parseInt(imgId) })
                        })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            if (data.success) { fadeRemove(item); dbImageCount = data.remaining; refreshCount(); }
                            else { showAlert({ title: '删除失败', msg: '图片未能删除，请稍后重试。' }); btn.disabled = false; }
                        });
                    }
                });
                return;
            }
            var tmpUrl = btn.getAttribute('data-tmp-url');
            if (tmpUrl) {
                pendingTmpFiles = pendingTmpFiles.filter(function(f) { return f.url !== tmpUrl; });
                fetch('upload.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify({ action: 'delete_tmp_file', img_url: tmpUrl })
                });
                fadeRemove(item);
                refreshCount();
            }
        });
    }

    (function() {
        var dz = document.getElementById('dropzone');
        var inp = document.getElementById('fileInput');
        var pa = document.getElementById('progressArea');
        var grd = document.getElementById('imageGrid');
        if (!dz) return;
        dz.addEventListener('click', function() { inp.click(); });
        ['dragenter', 'dragover'].forEach(function(ev) { dz.addEventListener(ev, function(e) { e.preventDefault(); dz.classList.add('drag-over'); }); });
        ['dragleave', 'drop'].forEach(function(ev) { dz.addEventListener(ev, function(e) { e.preventDefault(); dz.classList.remove('drag-over'); }); });
        dz.addEventListener('drop', function(e) { handleFiles(e.dataTransfer.files); });
        inp.addEventListener('change', function() { handleFiles(this.files); inp.value = ''; });

        function handleFiles(fl) {
            var files = Array.prototype.slice.call(fl).filter(function(f) { return f.type.indexOf('image/') === 0; });
            if (!files.length) { showAlert({ title: '提示', msg: '请选择图片文件' }); return; }
            pa.innerHTML = '<div class="upload-progress"><div id="ptxt">准备上传 0/' + files.length + '</div><div class="progress-bar"><div class="progress-fill" id="pfill"></div></div></div>';
            var pfill = document.getElementById('pfill'), ptxt = document.getElementById('ptxt');
            var results = [], done = 0, queue = [], CC = 3;
            function one(file, idx, cb) {
                showGrid();
                var url = URL.createObjectURL(file);
                var div = document.createElement('div');
                div.className = 'image-grid-item img-uploading';
                div.innerHTML = '<img src="' + url + '">';
                grd.appendChild(div);
                var fd = new FormData(); fd.append('files[]', file);
                fetch('upload.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                .then(function(d) { if (d.success && d.files) results[idx] = d.files[0]; else if (d.error) showAlert({ title: '上传失败', msg: d.error }); })
                .catch(function(err) { showAlert({ title: '上传失败', msg: '图片上传失败：' + err.message }); })
                .finally(function() {
                    var real = results[idx];
                    if (real) { div.replaceWith(makeTmpGridItem(real)); pendingTmpFiles.push(real); }
                    else { div.className = 'image-grid-item img-error'; div.textContent = '上传失败'; }
                    URL.revokeObjectURL(url);
                    done++;
                    pfill.style.width = Math.round(done / files.length * 100) + '%';
                    ptxt.textContent = '图片上传中 ' + done + '/' + files.length;
                    if (done === files.length) { ptxt.textContent = '已上传 ' + files.length + ' 张'; refreshCount(); }
                    cb();
                });
            }
            function q() { while (queue.length && queue[0].active < CC) { var t = queue.shift(); t.active = true; one(t.file, t.idx, q); } }
            files.forEach(function(f, i) { queue.push({ file: f, idx: i, active: 0 }); });
            q();
        }
    })();

    (function() {
        var dz = document.getElementById('docxDropzone');
        var inp = document.getElementById('docxInput');
        if (!dz) return;
        dz.addEventListener('click', function() { inp.click(); });
        ['dragenter', 'dragover'].forEach(function(ev) { dz.addEventListener(ev, function(e) { e.preventDefault(); dz.classList.add('drag-over'); }); });
        ['dragleave', 'drop'].forEach(function(ev) { dz.addEventListener(ev, function(e) { e.preventDefault(); dz.classList.remove('drag-over'); }); });
        dz.addEventListener('drop', function(e) { handleDocx(e.dataTransfer.files); });
        inp.addEventListener('change', function() { handleDocx(this.files); inp.value = ''; });

        function handleDocx(fl) {
            var files = Array.prototype.slice.call(fl);
            if (!files.length) return;
            var f = files[0];
            if (!/\.docx$/i.test(f.name)) { showAlert({ title: '格式错误', msg: '只支持 .docx，请另存为 .docx' }); return; }
            var docName = f.name;
            var pa = document.getElementById('progressArea');
            pa.innerHTML = '<div class="upload-progress"><div id="ptxt">正在解析 <b>' + docName + '</b>...</div><div class="progress-bar"><div class="progress-fill" id="pfill" style="width:30%;"></div></div></div>';
            var pfill = document.getElementById('pfill'), ptxt = document.getElementById('ptxt');
            var fd = new FormData(); fd.append('docx', f);
            fetch('upload.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
            .then(function(d) {
                if (!d.success) { showAlert({ title: '解析失败', msg: 'Word 解析失败：' + (d.error || '未知错误') }); pa.innerHTML = ''; return; }
                ptxt.innerHTML = '从 <b>' + docName + '</b> 提取到 <b>' + (d.files.length || 0) + '</b> 张图片';
                pfill.style.width = '100%';
                d.files.forEach(function(f) { pendingTmpFiles.push(f); document.getElementById('imageGrid').appendChild(makeTmpGridItem(f)); });
                refreshCount();
            })
            .catch(function(err) { showAlert({ title: '上传失败', msg: 'Word 上传失败：' + err.message }); pa.innerHTML = ''; });
        }
    })();

    (function() {
        var btn = document.getElementById('btnPublish');
        var hint = document.getElementById('saveHint');
        if (!btn) return;
        var tmr = null;
        function setHint(m, ok) {
            hint.textContent = m;
            hint.className = 'save-hint ' + (ok ? 'ok' : 'err');
            if (tmr) clearTimeout(tmr);
            if (ok) tmr = setTimeout(function() { hint.textContent = ''; hint.className = 'save-hint'; }, 4000);
        }
        btn.addEventListener('click', function() {
            var title = document.getElementById('postTitle').value.trim();
            var postDate = document.getElementById('postDate').value.trim();
            var statusRadio = document.querySelector('input[name="postStatus"]:checked');
            var status = statusRadio ? parseInt(statusRadio.value) : 1;
            var dateRe = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/;
            if (!dateRe.test(postDate)) {
                showAlert({ title: '发布时间格式错误', msg: '格式应为：<br><code>2026-12-30 11:30:00</code>' });
                return;
            }
            var now = new Date();
            var postTs = new Date(postDate.replace(/-/g, '/')).getTime();
            if (status === 1 && postTs > now.getTime() + 60000) {
                showConfirm({
                    title: '定时发布',
                    msg: '发布时间 <strong>' + postDate + '</strong> 是未来时间。<br>自动转为 <span class="count">草稿</span>，到时候手动发布。',
                    okText: '好的，存为草稿',
                    okType: 'primary',
                    onOk: function() { doPublish(title, postDate, 0); }
                });
                return;
            }
            doPublish(title, postDate, status);
        });
        function doPublish(title, postDate, status) {
            hint.textContent = '处理中...'; hint.className = 'save-hint';
            btn.disabled = true;
            var action;
            if (editPostId) { action = wasPublished ? 'update_post' : 'save_draft'; }
            else { action = 'publish_post'; }
            fetch('upload.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({
                    action: action,
                    post_id: editPostId,
                    post_title: title,
                    post_date: postDate,
                    post_status: status,
                    new_files: pendingTmpFiles
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btn.disabled = false;
                if (d.success) {
                    setHint(d.message, true);
                    setTimeout(function() {
                        if (!editPostId && d.post_id) location.href = 'post-edit.php?id=' + d.post_id;
                        else location.reload();
                    }, 800);
                } else { setHint('失败: ' + (d.error || ''), false); }
            })
            .catch(function() { btn.disabled = false; setHint('网络错误', false); });
        }
    })();
})();
