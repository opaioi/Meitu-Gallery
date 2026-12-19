<?php if (!defined('MEITU_ADMIN')) exit; ?>

            <p class="ext-back-link"><a href="extend.php" class="button button-secondary button-sm">← 返回功能扩展</a></p>

            <?php if ($flash): ?><?php echo $flash; ?><?php endif; ?>

            <?php
            // 迁移进度
            $migrated = (int)$cdnImages;
            $total    = (int)$totalImages;
            $percent  = $total > 0 ? min(100, round($migrated / $total * 100)) : 0;
            ?>

            <!-- ========== 运行概览 ========== -->
            <div class="wp-card imgbed-overview">
                <div class="wp-card-head">
                    <h2><i class="iconfont icon-tuchuangguanli"></i> 图床概览</h2>
                    <p>新图片自动上传 CDN，本地保留原件作为备份。</p>
                </div>

                <div class="imgbed-stats">
                    <div class="imgbed-stat">
                        <span class="imgbed-stat-label">图片总数</span>
                        <strong class="imgbed-stat-value"><?php echo number_format($totalImages); ?></strong>
                        <span class="imgbed-stat-note">媒体库全部记录</span>
                    </div>
                    <div class="imgbed-stat is-cdn">
                        <span class="imgbed-stat-label">CDN 已托管</span>
                        <strong class="imgbed-stat-value"><?php echo number_format($cdnImages); ?></strong>
                        <span class="imgbed-stat-note"><?php echo $percent; ?>% 已完成迁移</span>
                    </div>
                    <div class="imgbed-stat is-local">
                        <span class="imgbed-stat-label">待迁移</span>
                        <strong class="imgbed-stat-value"><?php echo number_format($localImages); ?></strong>
                        <span class="imgbed-stat-note">仍使用本地路径</span>
                    </div>
                </div>

                <?php if ($total > 0): ?>
                <div class="imgbed-progress-wrap">
                    <div class="imgbed-progress-head">
                        <span>迁移进度</span>
                        <strong><?php echo $percent; ?>%</strong>
                    </div>
                    <progress class="imgbed-progress" max="100" value="<?php echo $percent; ?>"><?php echo $percent; ?>%</progress>
                </div>
                <?php endif; ?>
            </div>

            <!-- ========== 图床配置 ========== -->
            <div class="wp-card">
                <div class="wp-card-head">
                    <h2>图床配置</h2>
                    <p>保存后立即生效；上传失败会自动降级为本地路径，不影响发布。</p>
                </div>

                <form method="post" class="wp-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="save_picbed_config">

                    <table class="form-table imgbed-form-table" role="presentation">
                        <tbody>

                        <tr>
                            <th scope="row">启用图床</th>
                            <td>
                                <?php echo csf_switch('enabled', picbed_enabled(), array(
                                    'aria_label' => '启用图床',
                                    'label_on'   => '已启用',
                                    'label_off'  => '已停用',
                                )); ?>
                                <p class="description">关闭后新图片仅保存在本地，已迁移的 CDN 链接不受影响。</p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label for="imgbed-provider">Provider 名称</label></th>
                            <td>
                                <input type="text" id="imgbed-provider" name="provider"
                                       value="<?php echo e($cfg['provider']); ?>"
                                       class="regular-text" placeholder="telegraph">
                                <p class="description">仅用于备注标识，可随意填写。</p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label for="imgbed-url">上传接口 URL</label></th>
                            <td>
                                <input type="url" id="imgbed-url" name="upload_url"
                                       value="<?php echo e($cfg['upload_url']); ?>"
                                       class="regular-text" placeholder="https://blog.javmm.eu.org/upload">
                                <p class="description">multipart POST 地址，文件字段名固定为 <code>file</code>。</p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label for="imgbed-timeout">超时时间</label></th>
                            <td class="imgbed-inline-cell">
                                <input type="text" id="imgbed-timeout" name="timeout"
                                       value="<?php echo (int)$cfg['timeout']; ?>"
                                       class="imgbed-input-mini">
                                <span class="imgbed-unit">秒</span>
                                <span class="description">建议 15–60 秒</span>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">本地文件保留</th>
                            <td>
                                <?php echo csf_switch('keep_local', !empty($cfg['keep_local']), array(
                                    'aria_label' => '本地文件保留',
                                    'label_on'   => '保留',
                                    'label_off'  => '删除',
                                )); ?>
                                <p class="description">推荐开启。保留本地原件，CDN 失效时可随时回滚。</p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">访客验证凭据</th>
                            <td>
                                <div class="imgbed-auth-row">
                                    <input type="text" name="http_basic_user"
                                           value="<?php echo e($cfg['http_basic_user']); ?>"
                                           class="imgbed-input-auth" placeholder="用户名（选填）"
                                           autocomplete="off">
                                    <input type="password" name="http_basic_pass"
                                           value="<?php echo e($cfg['http_basic_pass']); ?>"
                                           class="imgbed-input-auth" placeholder="密码（选填）"
                                           autocomplete="new-password">
                                </div>
                                <p class="description">
                                    仅当图床开启了 Basic Auth 访客验证时填写；当前 Telegraph 图床未开启，留空即可。
                                </p>
                            </td>
                        </tr>

                        </tbody>
                    </table>

                    <p class="submit-row">
                        <button type="submit" class="button button-primary">保存配置</button>
                    </p>
                </form>
            </div>

            <!-- ========== 工具：连通测试 + 存量迁移 ========== -->
            <div class="wp-card">
                <div class="wp-card-head">
                    <h2>迁移工具</h2>
                    <p>验证图床连通性，或将历史本地图片批量上传到 CDN。</p>
                </div>

                <div class="imgbed-tools">

                    <!-- 连通测试 -->
                    <div class="imgbed-tool">
                        <div class="imgbed-tool-head">
                            <h3>连通性测试</h3>
                            <p>上传一张 1×1 测试图片，验证接口与凭据是否可用。</p>
                        </div>
                        <?php if ($testResult): ?>
                        <div class="flash <?php echo $testResult['ok'] ? 'flash-success' : 'flash-error'; ?> imgbed-tool-result">
                            <strong><?php echo $testResult['ok'] ? '✓ 测试成功' : '✗ 测试失败'; ?></strong>
                            <?php echo e($testResult['message']); ?>
                            <?php if (!empty($testResult['url'])): ?>
                                <br><code><?php echo e($testResult['url']); ?></code>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <form method="post" class="imgbed-tool-bar">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="test_picbed">
                            <button type="submit" class="button button-secondary">测试连通性</button>
                        </form>
                    </div>

                    <!-- 存量迁移 -->
                    <div class="imgbed-tool">
                        <div class="imgbed-tool-head">
                            <h3>存量图片迁移</h3>
                            <p>将数据库中 <code>uploads/</code> 开头的图片逐批上传，成功后替换为 CDN 链接。</p>
                        </div>

                        <?php if ($migrateResult): ?>
                        <div class="flash <?php echo $migrateResult['fail'] > 0 ? 'flash-error' : 'flash-success'; ?> imgbed-tool-result">
                            <strong>本轮完成：</strong>
                            成功 <?php echo (int)$migrateResult['ok']; ?> ·
                            跳过 <?php echo (int)$migrateResult['skip']; ?> ·
                            失败 <?php echo (int)$migrateResult['fail']; ?>
                            <?php if ($migrateResult['done']): ?>
                                <br>✓ 所有图片已迁移完毕。
                            <?php else: ?>
                                <br>剩余 <?php echo (int)$migrateResult['remaining']; ?> 张，可继续执行。
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if ($localImages > 0): ?>
                        <form method="post" class="imgbed-tool-bar">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="migrate_picbed">
                            <label for="migrate-limit" class="imgbed-inline-label">每批</label>
                            <select id="migrate-limit" name="limit" class="imgbed-select-mini">
                                <option value="10">10 张</option>
                                <option value="50" selected>50 张</option>
                                <option value="100">100 张</option>
                                <option value="200">200 张</option>
                            </select>
                            <button type="submit" class="button button-primary"
                                    <?php echo picbed_enabled() ? '' : 'disabled'; ?>>开始迁移</button>
                            <?php if (!picbed_enabled()): ?>
                                <span class="description">请先启用图床</span>
                            <?php endif; ?>
                        </form>
                        <?php else: ?>
                        <div class="imgbed-tool-bar">
                            <span class="imgbed-all-done">✓ 全部已是 CDN 链接</span>
                        </div>
                        <?php endif; ?>
                    </div>

                </div>
            </div>
