<?php
/**
 * 数据库查看器 —— 视图
 * 变量由控制器 admin/db.php 准备：
 *   $flash $table_info $db_name $current_table $page $per_page
 *   $total_rows $table_cols $table_data $sql_result $sql_cols
 *   $recent_backups
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <?php echo $flash; ?>

            <div class="db-layout">

                <!-- 左栏：表列表 -->
                <aside class="db-sidebar">
                    <div class="db-sidebar-head">
                        <div class="db-sidebar-title">
                            <i class="iconfont icon-database"></i>
                            <span><?php echo e($db_name); ?></span>
                        </div>
                    </div>
                    <ul class="db-table-list">
                        <?php foreach ($table_info as $t): ?>
                        <li class="<?php echo $current_table === $t['name'] ? 'active' : ''; ?>">
                            <a href="?table=<?php echo urlencode($t['name']); ?>">
                                <span><i class="iconfont icon-list"></i> <?php echo e($t['name']); ?></span>
                                <span class="count"><?php echo $t['count']; ?></span>
                            </a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="db-sidebar-footer">
                        <form method="post" id="reset-form">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="reset_db">
                            <button type="button" class="button button-danger button-full" id="reset-btn">
                                重置数据库
                            </button>
                        </form>
                    </div>
                </aside>

                <!-- 右栏：表数据 + SQL -->
                <div class="db-main">

                    <!-- 表数据 / 总览 -->
                    <div class="wp-card">
                        <?php if ($current_table): ?>

                        <div class="db-toolbar">
                            <h3>
                                <a href="db.php" class="button button-secondary button-sm db-back-link" title="返回数据库总览">
                                    <i class="iconfont icon-arrow-left"></i> 返回总览
                                </a>
                                <i class="iconfont icon-list"></i> <?php echo e($current_table); ?>
                                <span class="meta">(<?php echo $total_rows; ?> 行)</span>
                            </h3>
                            <form method="post">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="export_table_sql">
                                <input type="hidden" name="table" value="<?php echo e($current_table); ?>">
                                <button type="submit" class="button button-secondary">导出 SQL</button>
                            </form>
                            <form method="post">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="export_csv">
                                <input type="hidden" name="table" value="<?php echo e($current_table); ?>">
                                <button type="submit" class="button button-secondary">导出 CSV</button>
                            </form>
                            <form method="post">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="export_json">
                                <input type="hidden" name="table" value="<?php echo e($current_table); ?>">
                                <button type="submit" class="button button-secondary">导出 JSON</button>
                            </form>
                        </div>

                        <div class="db-table-scroll">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th class="col-index">#</th>
                                    <?php foreach ($table_cols as $col): ?>
                                    <th><?php echo e($col); ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($table_data)): ?>
                                    <?php foreach ($table_data as $i => $row): ?>
                                    <tr>
                                        <td class="col-index-num"><?php echo ($page - 1) * $per_page + $i + 1; ?></td>
                                        <?php foreach ($table_cols as $col): ?>
                                        <td class="db-cell-ellipsis">
                                            <?php
                                            $val = $row[$col] ?? null;
                                            if ($val === null) echo '<span class="db-null">NULL</span>';
                                            else echo e($val);
                                            ?>
                                        </td>
                                        <?php endforeach; ?>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr class="empty-row"><td colspan="<?php echo count($table_cols) + 1; ?>">（空表）</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                        </div>

                        <?php if ($total_pages > 1): ?>
                        <?php
                        pagination(array(
                            'total'         => $total_rows,
                            'page'          => $page,
                            'per_page'      => $per_page,
                            'base_url'      => 'db.php',
                            'add_params'    => array('table' => $current_table),
                            'class'         => 'admin',
                            'extra_class'   => 'db-pagination',
                            'show_info'     => false,
                            'show_disabled' => false,
                        ));
                        ?>
                        <?php endif; ?>

                        <?php else: ?>

                        <!-- 无选中表：显示总览 -->
                        <div class="db-toolbar">
                            <h3><i class="iconfont icon-DB"></i> 数据库总览</h3>
                            <form method="post">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="backup_now">
                                <button type="submit" class="button button-primary">立即备份</button>
                            </form>
                            <form method="post">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="export_db_sql">
                                <button type="submit" class="button button-secondary">导出全库 SQL</button>
                            </form>
                        </div>
                        <table class="admin-table">
                            <thead><tr><th>表名</th><th>行数</th><th>操作</th></tr></thead>
                            <tbody>
                                <?php foreach ($table_info as $t): ?>
                                <tr>
                                    <td><i class="iconfont icon-list"></i> <a href="?table=<?php echo urlencode($t['name']); ?>"><?php echo e($t['name']); ?></a></td>
                                    <td><?php echo $t['count']; ?></td>
                                    <td><a href="?table=<?php echo urlencode($t['name']); ?>" class="button button-secondary button-sm">查看</a></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <?php if (!empty($recent_backups)): ?>
                        <div class="wp-card-head">
                            <h2>最近备份</h2>
                            <p>显示最近 5 份完整数据库备份；每周自动保留最新 20 份。
                               <a href="backups.php">管理全部备份 →</a>
                            </p>
                        </div>
                        <table class="admin-table">
                            <thead><tr><th>备份文件</th><th>创建时间</th><th>大小</th><th>操作</th></tr></thead>
                            <tbody>
                                <?php foreach ($recent_backups as $backup): ?>
                                <tr>
                                    <td><?php echo e($backup['filename']); ?></td>
                                    <td><?php echo e(date('Y-m-d H:i:s', $backup['mtime'])); ?></td>
                                    <td><?php echo e(mt_format_backup_size($backup['size'])); ?></td>
                                    <td>
                                        <a href="?action=download_backup&amp;file=<?php echo urlencode($backup['filename']); ?>" class="button button-secondary button-sm">下载</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php endif; ?>

                        <?php endif; ?>
                    </div>

                    <!-- SQL 查询运行器 -->
                    <div class="wp-card">
                        <div class="wp-card-head">
                            <h2><i class="iconfont icon-sqlchaxun"></i> SQL 查询（只读）</h2>
                            <p>仅允许 SELECT / PRAGMA / EXPLAIN</p>
                        </div>
                        <div class="wp-form">
                            <form method="post">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="run_sql">
                                <table class="form-table">
                                    <tr>
                                        <th scope="row"><label for="sql-text">SQL 语句</label></th>
                                        <td>
                                            <textarea id="sql-text" name="sql" class="db-sql-textarea" placeholder="SELECT * FROM meitu_options LIMIT 10;
PRAGMA table_info(meitu_images);"></textarea>
                                        </td>
                                    </tr>
                                </table>
                                <p class="submit-row">
                                    <button type="submit" class="button button-primary">执行查询</button>
                                </p>
                            </form>

                            <?php if (!empty($sql_result)): ?>
                            <div class="db-sql-result">
                            <table class="admin-table">
                                <thead><tr>
                                    <?php foreach ($sql_cols as $c): ?><th><?php echo e($c); ?></th><?php endforeach; ?>
                                </tr></thead>
                                <tbody>
                                    <?php foreach ($sql_result as $row): ?>
                                    <tr>
                                        <?php foreach ($sql_cols as $c): ?>
                                        <td class="db-cell-ellipsis">
                                            <?php
                                            $v = $row[$c] ?? null;
                                            if ($v === null) echo '<span class="db-null">NULL</span>';
                                            else echo e($v);
                                            ?>
                                        </td>
                                        <?php endforeach; ?>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                </div><!-- /.db-main -->
            </div><!-- /.db-layout -->
