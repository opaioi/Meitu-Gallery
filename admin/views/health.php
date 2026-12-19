<?php
/**
 * 站点健康 —— 视图
 * 变量由控制器 admin/health.php 准备：
 *   $health_ran          是否已执行巡检
 *   $health_groups       检查分组（所有页都显示）
 *   $health_checks       巡检结果（未执行时为空数组）
 *   $health_summary      {ok,warning,error} 计数
 *   $health_overall_status / $health_overall_text
 *   $health_status_labels
 *
 * 未执行时只展示"待检查项"说明和开始按钮，不做任何只读探测。
 */
if (!defined('MEITU_ADMIN')) exit;
?>

            <p class="ext-back-link"><a href="extend.php" class="button button-secondary button-sm">← 返回功能扩展</a></p>

            <?php if (!$health_ran): ?>
            <!-- ========== 未执行：待检查项说明 + 开始按钮 ========== -->
            <div class="wp-card health-prepare">
                <div class="wp-card-head">
                    <h2><i class="iconfont icon-dashboard"></i> 站点健康</h2>
                    <p>只读检查运行环境、目录权限、数据库与备份概况；不会自动修复、清理或修改业务数据。</p>
                </div>

                <div class="health-prepare-hero">
                    <div class="health-prepare-badge">
                        <i class="iconfont icon-dashboard"></i>
                    </div>
                    <h3>站点尚未执行过健康检查</h3>
                    <p>点击下方「开始检查」按钮，系统会对 <strong><?php echo count($health_groups); ?></strong> 组关键项逐一探测，
                       包括目录权限、PHP 扩展、数据库连接、备份完整性与磁盘空间。</p>
                </div>

                <div class="health-group-grid">
                    <?php foreach ($health_groups as $group): ?>
                    <div class="health-group-card">
                        <div class="health-group-icon"><i class="iconfont icon-list"></i></div>
                        <div class="health-group-body">
                            <h4><?php echo e($group['title']); ?></h4>
                            <p><?php echo e($group['description']); ?></p>
                        </div>
                        <div class="health-group-status health-status-pending">待检</div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <form method="post" class="wp-form health-run-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="run_health_check">
                    <button type="submit" class="button button-primary button-large health-run-btn">
                        <i class="iconfont icon-dashboard"></i> ▶ 开始检查
                    </button>
                    <p class="health-run-note">只读操作 · 不会触发备份、清理或数据库维护</p>
                </form>
            </div>

            <?php else: ?>

            <!-- ========== 已执行：巡检总览 ========== -->
            <div class="wp-card health-overview health-overview-<?php echo e($health_overall_status); ?>">
                <div class="wp-card-head">
                    <h2><i class="iconfont icon-dashboard"></i> 站点健康</h2>
                    <p>只读检查运行环境、目录权限、数据库与备份概况；不会自动修复、清理或修改业务数据。详细备份列表与手动创建请前往 <a href="backups.php">数据库备份</a>，操作与登录日志请前往 <a href="logs.php">日志管理</a>。</p>
                    <span class="health-status health-status-<?php echo e($health_overall_status); ?>">
                        <?php echo e($health_status_labels[$health_overall_status]); ?>
                    </span>
                </div>
                <div class="health-overview-body">
                    <div class="health-overview-result">
                        <strong><?php echo e($health_overall_text); ?></strong>
                        <span>检查时间：<?php echo e(date('Y-m-d H:i:s')); ?></span>
                    </div>
                    <div class="health-summary" aria-label="检查结果统计">
                        <span class="health-summary-item health-summary-ok">
                            <b><?php echo (int) $health_summary['ok']; ?></b> 正常
                        </span>
                        <span class="health-summary-item health-summary-warning">
                            <b><?php echo (int) $health_summary['warning']; ?></b> 警告
                        </span>
                        <span class="health-summary-item health-summary-error">
                            <b><?php echo (int) $health_summary['error']; ?></b> 不可用
                        </span>
                    </div>
                    <form method="post" class="health-rerun-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="run_health_check">
                        <button type="submit" class="button button-secondary">↻ 重新检查</button>
                    </form>
                </div>
            </div>

            <!-- ========== 分组检查结果 ========== -->
            <?php foreach ($health_groups as $group_key => $group): ?>
            <div class="wp-card health-group" id="health-<?php echo e($group_key); ?>">
                <div class="wp-card-head">
                    <h2><?php echo e($group['title']); ?></h2>
                    <p><?php echo e($group['description']); ?></p>
                </div>
                <div class="health-table-scroll">
                    <table class="admin-table health-check-table">
                        <thead>
                            <tr>
                                <th class="health-col-name">检查项</th>
                                <th class="health-col-status">状态</th>
                                <th class="health-col-value">当前值</th>
                                <th class="health-col-advice">说明与建议</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($health_checks[$group_key] as $check): ?>
                            <tr>
                                <td class="health-check-name"><?php echo e($check['name']); ?></td>
                                <td>
                                    <span class="health-status health-status-<?php echo e($check['status']); ?>">
                                        <?php echo e($health_status_labels[$check['status']]); ?>
                                    </span>
                                </td>
                                <td class="health-check-value"><?php echo e($check['value']); ?></td>
                                <td class="health-check-advice"><?php echo e($check['advice']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endforeach; ?>

            <p class="health-footnote">
                每周自动创建 1 份 weekly 备份，手动与自动统一保留最新 20 份。操作与登录日志按日期只读展示，不提供在线删除。
            </p>

            <?php endif; // end $health_ran ?>
