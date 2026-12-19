<?php
/**
 * 日志管理 —— 视图
 * 变量由控制器 admin/logs.php 准备：
 *   $log_tab $log_date $date_invalid $log_rows $log_empty_message $today
 *   $pager {total, page, per_page, pages}  $base_pager_url
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <?php if ($date_invalid): ?>
            <div class="flash flash-error">日期参数无效，已显示今天（<?php echo e($today); ?>）的日志。请使用 YYYY-MM-DD 格式。</div>
            <?php endif; ?>

            <p class="ext-back-link"><a href="extend.php" class="button button-secondary button-sm">← 返回功能扩展</a></p>

            <div class="wp-card logs-section">
                <div class="wp-card-head">
                    <h2><i class="iconfont icon-list"></i> 日志管理</h2>
                    <p>查看管理员操作与登录日志，支持按日期筛选。本页只读，不提供删除/清空功能。</p>
                </div>

                <div class="logs-filter-row">
                    <nav class="logs-tabs" aria-label="日志类型">
                        <a href="logs.php?tab=operation&amp;date=<?php echo e(urlencode($log_date)); ?>"
                           class="button <?php echo $log_tab === 'operation' ? 'button-primary' : 'button-secondary'; ?>"
                           <?php echo $log_tab === 'operation' ? 'aria-current="page"' : ''; ?>>操作日志</a>
                        <a href="logs.php?tab=login&amp;date=<?php echo e(urlencode($log_date)); ?>"
                           class="button <?php echo $log_tab === 'login' ? 'button-primary' : 'button-secondary'; ?>"
                           <?php echo $log_tab === 'login' ? 'aria-current="page"' : ''; ?>>登录日志</a>
                    </nav>
                    <form method="get" action="logs.php" class="logs-date-form">
                        <input type="hidden" name="tab" value="<?php echo e($log_tab); ?>">
                        <input type="date" name="date" value="<?php echo e($log_date); ?>" required>
                        <button type="submit" class="button button-primary">查看日期</button>
                        <a href="logs.php?tab=<?php echo e(urlencode($log_tab)); ?>" class="button button-secondary">回到今天</a>
                    </form>
                </div>

                <div class="logs-table-scroll">
                    <table class="admin-table logs-table">
                        <thead>
                            <tr>
                                <th class="logs-col-time">时间</th>
                                <th class="logs-col-ip">IP</th>
                                <th class="logs-col-user">用户</th>
                                <th class="logs-col-event">事件</th>
                                <th>上下文 JSON</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($log_rows)): ?>
                                <?php foreach ($log_rows as $log): ?>
                                <tr>
                                    <td class="logs-cell-time"><?php echo e($log['time']); ?></td>
                                    <td class="logs-cell-ip"><?php echo e($log['ip']); ?></td>
                                    <td class="logs-cell-user"><?php echo e($log['user']); ?></td>
                                    <td class="logs-cell-event"><?php echo e($log['event']); ?></td>
                                    <td><pre class="logs-context"><?php echo e($log['context']); ?></pre></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                            <tr>
                                <td colspan="5" class="logs-empty">
                                    <?php echo e($log_empty_message); ?>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($pager['pages']) && $pager['pages'] > 1): ?>
                <div class="logs-pagination">
                    <span class="logs-pager-info">
                        共 <?php echo (int) $pager['total']; ?> 条 · 第 <?php echo (int) $pager['page']; ?> / <?php echo (int) $pager['pages']; ?> 页
                    </span>
                    <div class="logs-pager-links">
                        <?php
                        $page = (int) $pager['page'];
                        $pages = (int) $pager['pages'];
                        $base = $base_pager_url;

                        // 上一页
                        if ($page > 1): ?>
                            <a class="button button-secondary" href="<?php echo e($base); ?>&amp;page=<?php echo $page - 1; ?>">上一页</a>
                        <?php else: ?>
                            <span class="button button-secondary disabled">上一页</span>
                        <?php endif;

                        // 页码：最多显示 5 个
                        $start = max(1, $page - 2);
                        $end = min($pages, $start + 4);
                        if ($end - $start < 4) $start = max(1, $end - 4);
                        for ($i = $start; $i <= $end; $i++):
                            if ($i === $page): ?>
                                <span class="button button-primary disabled"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a class="button button-secondary" href="<?php echo e($base); ?>&amp;page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            <?php endif;
                        endfor;

                        // 下一页
                        if ($page < $pages): ?>
                            <a class="button button-secondary" href="<?php echo e($base); ?>&amp;page=<?php echo $page + 1; ?>">下一页</a>
                        <?php else: ?>
                            <span class="button button-secondary disabled">下一页</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
