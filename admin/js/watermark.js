/**
 * 水印设置页交互
 * 1. 文字/图片面板切换
 * 2. 九宫格选中态（兼容不支持 :has 的浏览器）
 * 3. 透明度实时数值
 */
(function () {
    'use strict';

    /* ---- 类型面板切换 ---- */
    var typeRadios = document.querySelectorAll('input[name="type"]');
    var textPanel = document.querySelector('.wm-panel-text');
    var imagePanel = document.querySelector('.wm-panel-image');

    function syncTypePanels() {
        var type = document.querySelector('input[name="type"]:checked');
        type = type ? type.value : 'text';
        if (textPanel) textPanel.classList.toggle('is-hidden', type !== 'text');
        if (imagePanel) imagePanel.classList.toggle('is-hidden', type !== 'image');
    }

    typeRadios.forEach(function (radio) {
        radio.addEventListener('change', syncTypePanels);
    });
    syncTypePanels();

    /* ---- 九宫格选中态 ---- */
    var posInputs = document.querySelectorAll('#wmPosition input[name="position"]');

    function syncPositionCells() {
        posInputs.forEach(function (input) {
            var cell = input.closest('.wm-pos-cell');
            if (cell) cell.classList.toggle('checked', input.checked);
        });
    }

    posInputs.forEach(function (input) {
        input.addEventListener('change', syncPositionCells);
    });
    syncPositionCells();

    /* ---- 透明度数值 ---- */
    var opacity = document.getElementById('wmOpacity');
    var opacityValue = document.getElementById('wmOpacityValue');
    if (opacity && opacityValue) {
        opacity.addEventListener('input', function () {
            opacityValue.textContent = opacity.value + '%';
        });
    }

    /* ---- 实时预览 ---- */
    var previewBtn = document.getElementById('wmPreviewBtn');
    var previewImg = document.getElementById('wmPreviewImg');
    var previewFrame = previewImg ? previewImg.closest('.wm-preview-frame') : null;
    var previewStatus = document.getElementById('wmPreviewStatus');
    var previewObjectUrl = null;

    function setPreviewStatus(text, isError) {
        if (!previewStatus) return;
        previewStatus.textContent = text || '';
        previewStatus.classList.toggle('is-error', !!isError);
    }

    function generatePreview() {
        if (!previewBtn || !previewImg) return;

        var form = document.getElementById('watermarkForm');
        var fd = new FormData(form);
        var payload = {
            type: fd.get('type') || 'text',
            text: fd.get('text') || '',
            font: fd.get('font') || '',
            size: fd.get('size') || 20,
            color: fd.get('color') || '#ffffff',
            opacity: fd.get('opacity') || 80,
            position: fd.get('position') || 9,
            offset_x: fd.get('offset_x') || 0,
            offset_y: fd.get('offset_y') || 0,
            image_scale: fd.get('image_scale') || 20
        };

        previewBtn.disabled = true;
        if (previewFrame) previewFrame.classList.add('is-loading');
        setPreviewStatus('正在生成…', false);

        fetch('watermark-preview.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'image/jpeg' },
            body: JSON.stringify(payload),
            credentials: 'same-origin'
        })
            .then(function (res) {
                if (!res.ok) {
                    return res.json().catch(function () { return {}; }).then(function (j) {
                        throw new Error(j.error || ('请求失败 (' + res.status + ')'));
                    });
                }
                return res.blob();
            })
            .then(function (blob) {
                if (previewObjectUrl) URL.revokeObjectURL(previewObjectUrl);
                previewObjectUrl = URL.createObjectURL(blob);
                previewImg.src = previewObjectUrl;
                setPreviewStatus('预览已更新（未保存）', false);
            })
            .catch(function (err) {
                setPreviewStatus(err.message || '预览失败', true);
            })
            .finally(function () {
                previewBtn.disabled = false;
                if (previewFrame) previewFrame.classList.remove('is-loading');
            });
    }

    if (previewBtn) {
        previewBtn.addEventListener('click', generatePreview);
    }
})();
