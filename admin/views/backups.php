<?php
/**
 * 备份管理 —— 视图
 * 变量由控制器 admin/backups.php 准备：
 *   $flash $backups $total_count $latest_backup
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <?php if ($flash): ?><?php echo $flash; ?><?php endif; ?>

            <p class="ext-back-link"><a href="extend.php" class="button button-secondary button-sm">← 返回功能扩展</a></p>

            <div class="wp-card backups-intro">
                <div class="wp-card-head">
                    <h2><i class="iconfont icon-database"></i> 备份管理</h2>
                    <p>每周自动创建 1 份 weekly 备份；手动点击下方按钮可随时创建。手动与自动备份统一纳入 20 份总保留上限，超出时按文件时间最旧的自动删除。</p>
                </div>
                <div class="wp-form backups-actions">
                    <form method="post" class="backups-create-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="create_backup">
                        <button type="submit" class="button button-primary backups-create-btn">
                            <i class="iconfont icon-save"></i> 立即创建完整备份
                        </button>
                    </form>
                    <?php if (!empty($latest_backup)): ?>
                    <p class="backups-latest-hint">
                        最近一份：<?php echo e($latest_backup['filename']); ?> ·
                        <?php echo e(mt_format_backup_size($latest_backup['size'])); ?> ·
                        <?php echo e(date('Y-m-d H:i:s', (int) $latest_backup['mtime'])); ?>
                    </p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="wp-card backups-list">
                <div class="wp-card-head">
                    <h2>备份列表</h2>
                    <p>共 <?php echo (int) $total_count; ?> 份（最多显示最新 20 份）。下载经过 CSRF 与文件名/目录校验。</p>
                </div>
                <?php if (!empty($backups)): ?>
                <div class="backups-table-scroll">
                    <table class="admin-table backups-table">
                        <thead>
                            <tr>
                                <th class="backups-col-filename">备份文件</th>
                                <th class="backups-col-time">创建时间</th>
                                <th class="backups-col-size">大小</th>
                                <th class="backups-col-action">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($backups as $backup): ?>
                            <tr>
                                <td class="backups-filename"><?php echo e($backup['filename']); ?></td>
                                <td><?php echo e(date('Y-m-d H:i:s', (int) $backup['mtime'])); ?></td>
                                <td><?php echo e(mt_format_backup_size($backup['size'])); ?></td>
                                <td>
                                    <form method="post" class="backups-inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="download_backup">
                                        <input type="hidden" name="file" value="<?php echo e($backup['filename']); ?>">
                                        <button type="submit" class="button button-secondary backups-btn-sm">下载</button>
                                    </form>
                                    <form method="post" class="backups-inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete_backup">
                                        <input type="hidden" name="file" value="<?php echo e($backup['filename']); ?>">
                                        <button type="submit" class="button button-danger backups-btn-sm"
                                                data-confirm="确定删除 <?php echo e($backup['filename']); ?> ？此操作不可恢复">删除</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="backups-empty">
                    暂无可显示的备份文件。请点击上方"立即创建完整备份"按钮生成第一份。
                </div>
                <?php endif; ?>
            </div>

            <p class="backups-footnote">
                备份目录位于 data/backups/，命名格式为 <code>database-Ymd-His-{tag}.db</code>。自动备份 tag 为 weekly，手动备份 tag 为 manual。两份均为完整 SQLite 快照，建议定期下载到独立存储做离线备份。
            </p>
