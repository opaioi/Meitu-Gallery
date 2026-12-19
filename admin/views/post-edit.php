<?php
/**
 * 写文章 / 编辑文章 / 继续编辑草稿 —— 视图
 * 变量由控制器 admin/post-edit.php 准备：
 *   $edit_id $post $images $default_title $default_date $default_status
 *   $is_draft $is_published
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <div class="post-editor"
                 data-edit-id="<?php echo $edit_id; ?>"
                 data-was-published="<?php echo $is_published ? '1' : '0'; ?>"
                 data-root="../"
                 data-db-image-count="<?php echo count($images); ?>">
                <div class="post-editor-main">
                    <div class="editor-wrap">
                        <input type="text" id="postTitle" class="post-title-input"
                               value="<?php echo e($default_title); ?>"
                               placeholder="标题（允许为空）">
                        <div class="preview-section">
                            <div class="preview-header">
                                <h3><i class="iconfont icon-image"></i> 图集图片
                                    <?php if ($is_draft): ?><span class="draft-tag">（草稿中）</span><?php endif; ?>
                                </h3>
                                <span class="count-badge"><span id="imageCount"><?php echo count($images); ?></span> 张</span>
                            </div>
                            <div class="upload-row">
                                <div class="inline-dropzone" id="dropzone">
                                    <div class="dz-icon"><i class="iconfont icon-image"></i></div>
                                    <div class="dz-text">图片上传</div>
                                    <div class="dz-hint">点击选择，或拖拽<br>JPG/PNG/GIF/WEBP，多张</div>
                                    <input type="file" id="fileInput" accept="image/*" multiple>
                                </div>
                                <div class="inline-dropzone docx" id="docxDropzone">
                                    <div class="dz-icon"><i class="iconfont icon-article"></i></div>
                                    <div class="dz-text">Word 文档</div>
                                    <div class="dz-hint">上传 .docx 提取全部图片<br>旧版 .doc 请另存为 .docx</div>
                                    <input type="file" id="docxInput" accept=".docx">
                                </div>
                            </div>
                            <p class="upload-hint">
                                单次直接选择图片最多 30 张，单张 ≤ 10MB；Word(.docx) 单文件 ≤ 50MB（解压后总量），最多 2000 个 zip 条目。
                            </p>
                            <div id="progressArea"></div>

                            <?php if (!empty($images)): ?>
                            <div class="image-grid" id="imageGrid">
                                <?php foreach ($images as $img): ?>
                                <div class="image-grid-item" data-img-id="<?php echo $img['id']; ?>" data-img-url="<?php echo e($img['img_url']); ?>">
                                    <img src="../<?php echo e($img['img_url']); ?>" alt="<?php echo e($img['img_title']); ?>">
                                    <div class="hover-actions">
                                        <button type="button" data-action="delete" title="删除"><i class="iconfont icon-trash"></i></button>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php else: ?>
                            <div class="empty-hint" id="emptyHint">还没有图片，拖拽上面的上传区吧</div>
                            <div class="image-grid" id="imageGrid"></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="post-editor-side">
                    <div class="side-panel">
                        <h3>发布设置</h3>
                        <div class="field-row">
                            <div class="status-radio-group">
                                <label class="status-radio">
                                    <input type="radio" name="postStatus" value="0" <?php echo $default_status == 0 ? 'checked' : ''; ?>>
                                    <span>存为草稿</span>
                                </label>
                                <label class="status-radio">
                                    <input type="radio" name="postStatus" value="1" <?php echo $default_status == 1 ? 'checked' : ''; ?>>
                                    <span>直接发布</span>
                                </label>
                            </div>
                        </div>
                        <div class="field-row">
                            <label>发布时间</label>
                            <input type="text" id="postDate" value="<?php echo e($default_date); ?>" placeholder="2026-11-28 15:30:00">
                        </div>
                        <button type="button" id="btnPublish" class="btn-publish">
                            <?php echo $is_published ? '<i class="iconfont icon-save"></i> 保存修改' : ($default_status == 1 ? '发布文章' : '<i class="iconfont icon-save"></i> 保存草稿'); ?>
                        </button>
                        <div class="save-hint" id="saveHint"></div>
                    </div>
                    <?php if ($post): ?>
                    <div class="side-panel meta-panel">
                        <div><strong>ID：</strong><?php echo $edit_id; ?></div>
                        <div><strong>状态：</strong><?php echo $is_draft ? '<span class="status-draft">草稿</span>' : '<span class="status-published">已发布</span>'; ?></div>
                        <div><strong>创建：</strong><?php echo e($post['created_at']); ?></div>
                        <div><strong>图片数：</strong><?php echo count($images); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
