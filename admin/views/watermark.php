<?php
/**
 * 水印设置 —— 纯视图
 * 变量由 admin/watermark.php 准备：
 *   $config  $fonts  $gd_ok  $flash  $error
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <?php if ($flash): ?><div class="flash flash-success"><?php echo e($flash); ?></div><?php endif; ?>
            <?php if ($error): ?><div class="flash flash-error"><?php echo e($error); ?></div><?php endif; ?>

            <p class="ext-back-link"><a href="extend.php" class="button button-secondary button-sm">← 返回功能扩展</a></p>

            <?php if (!$gd_ok): ?>
            <div class="flash flash-error">服务器未启用 GD / FreeType，文字水印不可用；图片水印仍可使用。</div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" id="watermarkForm" class="wm-layout">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="image_current" value="<?php echo e($config['image']); ?>">

                <div class="wm-main">
                <!-- ===== 总开关 ===== -->
                <div class="wp-card wm-master-section">
                    <div class="wp-card-head">
                        <h2>水印总开关</h2>
                        <p>关闭后，新发布的图片不会添加任何水印；已有图片不受影响</p>
                    </div>
                    <div class="wp-form">
                        <table class="form-table">
                            <tr>
                                <th scope="row"><label for="wmEnabled">启用水印</label></th>
                                <td>
                                    <?php echo csf_switch('enabled', $config['enabled'], array(
                                        'id' => 'wmEnabled',
                                        'aria_label' => '启用水印',
                                        'label_on' => '已启用',
                                        'label_off' => '已停用',
                                    )); ?>
                                    <p class="description">仅对开启后新发布的图片生效，不会重复处理历史图片</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label>水印类型</label></th>
                                <td>
                                    <label class="wm-radio"><input type="radio" name="type" value="text" <?php echo $config['type'] === 'text' ? 'checked' : ''; ?>> 文字水印</label>
                                    <label class="wm-radio"><input type="radio" name="type" value="image" <?php echo $config['type'] === 'image' ? 'checked' : ''; ?>> 图片水印</label>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- ===== 文字设置 ===== -->
                <div class="wp-card wm-panel wm-panel-text">
                    <div class="wp-card-head">
                        <h2>文字水印</h2>
                        <p>支持中文需上传中文字体（.ttf / .otf）到 <code>admin/watermark/font/</code>（系统自带英文字体已在此目录）</p>
                    </div>
                    <div class="wp-form">
                        <table class="form-table">
                            <tr>
                                <th scope="row"><label for="wmText">水印文字</label></th>
                                <td>
                                    <input type="text" id="wmText" name="text" class="regular-text"
                                           value="<?php echo e($config['text']); ?>" placeholder="留空则使用站点标题">
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="wmFont">字体</label></th>
                                <td>
                                    <select id="wmFont" name="font">
                                        <?php foreach ($fonts as $name => $path): ?>
                                        <option value="<?php echo e($name); ?>" <?php echo $config['font'] === $name ? 'selected' : ''; ?>>
                                            <?php echo e($name); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="wmSize">字号 / 颜色</label></th>
                                <td class="wm-inline">
                                    <input type="number" id="wmSize" name="size" min="8" max="100" value="<?php echo (int) $config['size']; ?>" class="small-text"> px
                                    <input type="color" name="color" value="<?php echo e($config['color']); ?>" class="wm-color">
                                    <code><?php echo e($config['color']); ?></code>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- ===== 图片设置 ===== -->
                <div class="wp-card wm-panel wm-panel-image">
                    <div class="wp-card-head">
                        <h2>图片水印</h2>
                        <p>推荐透明底 PNG；宽度按原图百分比缩放</p>
                    </div>
                    <div class="wp-form">
                        <table class="form-table">
                            <tr>
                                <th scope="row"><label for="wmImageFile">水印图片</label></th>
                                <td>
                                    <?php if ($config['image']): ?>
                                    <div class="wm-current-image">
                                        <img src="../<?php echo e($config['image']); ?>?v=<?php echo time(); ?>" alt="当前水印图">
                                        <code><?php echo e($config['image']); ?></code>
                                    </div>
                                    <?php endif; ?>
                                    <input type="file" id="wmImageFile" name="watermark_image" accept="image/png,image/jpeg,image/webp">
                                    <p class="description">选择文件后，点击页面底部"保存设置"即可上传（与其他设置一起提交）</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="wmScale">宽度占比</label></th>
                                <td>
                                    <input type="number" id="wmScale" name="image_scale" min="5" max="100" value="<?php echo (int) $config['image_scale']; ?>" class="small-text"> %
                                    <p class="description">例如 20 表示水印宽度为原图宽度的 20%</p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- ===== 位置与外观 ===== -->
                <div class="wp-card">
                    <div class="wp-card-head">
                        <h2>位置与外观</h2>
                        <p>九宫格选择位置，微调偏移与透明度</p>
                    </div>
                    <div class="wp-form">
                        <table class="form-table">
                            <tr>
                                <th scope="row"><label>水印位置</label></th>
                                <td>
                                    <div class="wm-position-grid" id="wmPosition">
                                        <?php for ($i = 1; $i <= 9; $i++): ?>
                                        <label class="wm-pos-cell">
                                            <input type="radio" name="position" value="<?php echo $i; ?>" <?php echo (int) $config['position'] === $i ? 'checked' : ''; ?>>
                                            <span></span>
                                        </label>
                                        <?php endfor; ?>
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="wmOpacity">不透明度</label></th>
                                <td>
                                    <input type="range" id="wmOpacity" name="opacity" min="0" max="100" value="<?php echo (int) $config['opacity']; ?>" class="wm-range">
                                    <output for="wmOpacity" id="wmOpacityValue"><?php echo (int) $config['opacity']; ?>%</output>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="wmOffsetX">水平 / 垂直偏移</label></th>
                                <td class="wm-inline">
                                    <input type="number" id="wmOffsetX" name="offset_x" value="<?php echo (int) $config['offset_x']; ?>" class="small-text"> px
                                    <input type="number" name="offset_y" value="<?php echo (int) $config['offset_y']; ?>" class="small-text"> px
                                    <span class="description">可为负数，正数向右/向下</span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="wmMinW">最小处理尺寸</label></th>
                                <td class="wm-inline">
                                    宽 <input type="number" id="wmMinW" name="min_width" min="0" value="<?php echo (int) $config['min_width']; ?>" class="small-text"> px
                                    高 <input type="number" name="min_height" min="0" value="<?php echo (int) $config['min_height']; ?>" class="small-text"> px
                                    <p class="description">图片宽或高小于该值时跳过，避免小图被水印遮挡；0 表示不限制</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="wmQuality">JPEG 质量</label></th>
                                <td>
                                    <input type="number" id="wmQuality" name="jpeg_quality" min="30" max="100" value="<?php echo (int) $config['jpeg_quality']; ?>" class="small-text">
                                    <p class="description">30-100，数值越大画质越好、文件越大</p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <p class="submit-row">
                    <button type="submit" class="button button-primary">保存设置</button>
                    <a href="extend.php" class="button">返回功能扩展</a>
                </p>
                </div><!-- /.wm-main -->

                <!-- ===== 右侧预览栏 ===== -->
                <aside class="wm-side">
                    <div class="wp-card wm-preview-section">
                        <div class="wp-card-head">
                            <h2>效果预览</h2>
                            <div class="wm-preview-head-actions">
                                <span class="wm-preview-status" id="wmPreviewStatus"></span>
                                <button type="button" class="button button-primary" id="wmPreviewBtn">生成预览</button>
                            </div>
                        </div>
                        <div class="wp-form wm-preview-body">
                            <div class="wm-preview-frame">
                                <img id="wmPreviewImg" src="watermark-preview.php" alt="水印预览">
                                <div class="wm-preview-loading" id="wmPreviewLoading">生成中…</div>
                            </div>
                            <p class="description">套用当前表单设置，不保存、不修改真实图片。修改后点击"生成预览"；图片水印需先上传并保存。</p>
                        </div>
                    </div>
                </aside>
            </form>
