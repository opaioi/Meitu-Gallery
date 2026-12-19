<?php
/**
 * 媒体库 —— 视图
 * 变量由控制器 admin/media.php 准备：
 *   $search_title $filter_tmp $files $total_size $db_map $orphan_files
 *   $orphan_records $groups $total_pages $filtered_count $page $per_page
 * 可调用控制器中的 human_size()、rel_time() 及公共 pagination()。
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <!-- ========== 顶部工具栏 ========== -->
            <div class="page-toolbar">
                <div class="left">
                    <h3><i class="iconfont icon-image-phone"></i> 媒体库</h3>
                    <form method="get" class="toolbar-actions media-toolbar">
                        <div class="search-wrap">
                            <i class="iconfont icon-search"></i>
                            <input type="text" name="q" class="search-input" value="<?php echo e($search_title); ?>" placeholder="搜索文章标题..." data-select-on-focus>
                        </div>
                        <label class="filter-check">
                            <input type="checkbox" name="tmp" value="1" <?php echo $filter_tmp === 1 ? 'checked' : ''; ?>>
                            只看临时
                        </label>
                        <button type="submit" class="btn btn-secondary btn-sm">搜索</button>
                        <?php if ($search_title !== '' || $filter_tmp === 1): ?>
                            <a href="media.php" class="clear-link">清除筛选</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <!-- ========== 统计卡 ========== -->
            <div class="media-stats">
                <div class="stat"><div class="stat-num"><?php echo count($files); ?></div><div class="stat-label">总文件</div></div>
                <div class="stat"><div class="stat-num"><?php echo human_size($total_size); ?></div><div class="stat-label">占用空间</div></div>
                <div class="stat"><div class="stat-num"><?php echo count($db_map); ?></div><div class="stat-label">已关联文章</div></div>
                <div class="stat">
                    <div class="stat-num"><?php echo $orphan_files; ?></div>
                    <div class="stat-label">孤儿文件（磁盘可清）</div>
                </div>
                <?php if ($orphan_records > 0): ?>
                <div class="stat alert">
                    <div class="stat-num"><?php echo $orphan_records; ?></div>
                    <div class="stat-label">失效记录（DB 脏数据）</div>
                </div>
                <?php endif; ?>
            </div>

            <!-- ========== 有数据 ========== -->
            <?php if (!empty($groups)): ?>

                <!-- 批量操作栏 -->
                <div class="batch-bar" id="batchBar">
                    <button type="button" id="selectAllBtn" class="btn btn-secondary btn-sm">全选/反选</button>
                    <span class="count-info">已选 <b id="checkedCount">0</b> 个</span>
                    <button type="button" id="batchDelBtn" class="btn btn-danger btn-sm" disabled>批量删除</button>
                </div>

                <!-- 各组 -->
                <?php foreach ($groups as $key => $group): ?>
                <div class="date-group">
                    <div class="date-group-header<?php echo $group['is_tmp'] ? ' tmp' : ''; ?>">
                        <h4><?php echo $group['label']; ?></h4>
                        <span class="meta"><?php echo count($group['items']); ?> 个文件 · <?php echo human_size(array_sum(array_column($group['items'],'size'))); ?></span>
                    </div>
                    <div class="media-grid">
                        <?php foreach ($group['items'] as $f):
                            $db = $db_map[$f['path']] ?? null;
                            $title = $db ? ($db['post_title'] ?: '(无标题)') : '未使用';
                        ?>
                        <div class="media-item" data-path="<?php echo htmlspecialchars($f['path']); ?>"
                             data-img-id="<?php echo $db ? $db['id'] : 0; ?>">
                            <div class="check-wrap"><input type="checkbox" class="media-check"></div>
                            <a href="../<?php echo htmlspecialchars($f['path']); ?>" target="_blank" class="media-img-link">
                            <img src="../<?php echo htmlspecialchars($f['path']); ?>" alt="" loading="lazy">
                            </a>
                            <div class="hover-actions">
                                <button type="button" title="删除" data-action="delete" data-img-id="<?php echo $db ? $db['id'] : 0; ?>" data-path="<?php echo htmlspecialchars($f['path']); ?>"><i class="iconfont icon-trash"></i></button>
                            </div>
                            <div class="tag<?php echo $group['is_tmp'] ? ' tmp' : ''; ?>">
                                <div class="name"><?php echo htmlspecialchars($group['is_tmp'] ? '临时（未发布）' : $title); ?></div>
                                <div class="sub"><?php echo human_size($f['size']); ?> · <?php echo rel_time($f['mtime']); ?></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

            <?php else: ?>
                <div class="empty-hint"><i class="iconfont icon-image-phone"></i> uploads/ 目录暂无文件</div>
            <?php endif; ?>

            <!-- ========== 分页 ========== -->
            <?php if ($total_pages > 1):
                pagination(array(
                    'total'      => $filtered_count,
                    'page'       => $page,
                    'per_page'   => $per_page,
                    'base_url'   => 'media.php',
                    'add_params' => array('q' => $search_title, 'tmp' => $filter_tmp === 1 ? 1 : ''),
                    'class'      => 'admin',
                    'show_info'  => false,
                ));
            endif; ?>
