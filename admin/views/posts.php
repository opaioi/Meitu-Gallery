<?php
/**
 * 所有文章 —— 视图
 * 变量由控制器 admin/posts.php 准备：
 *   $flash $kw $filtered_count $total_posts $per_page $posts
 *   $total_pages $page
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <?php echo $flash; ?>

            <!-- 工具栏：标题 + 搜索 + 新建按钮 -->
            <div class="page-toolbar">
                <div class="left">
                    <h3>文章列表</h3>
                    <form method="GET" class="search-form">
                        <div class="search-wrap">
                            <i class="iconfont icon-search"></i>
                            <input type="text" name="kw" value="<?php echo e($kw); ?>" placeholder="搜索文章标题...">
                        </div>
                        <button type="submit" class="btn btn-secondary btn-sm">搜索</button>
                        <?php if ($kw !== ''): ?>
                        <a href="posts.php" class="btn btn-sm btn-secondary">清除</a>
                        <?php endif; ?>
                    </form>
                    <?php if ($kw !== ''): ?>
                    <span class="search-result-info">搜索 "<strong><?php echo e($kw); ?></strong>" 找到 <?php echo $filtered_count; ?> / <?php echo $total_posts; ?> 篇</span>
                    <?php endif; ?>

                    <form method="GET" class="per-page-form" title="每页显示数量">
                        <?php if ($kw !== ''): ?><input type="hidden" name="kw" value="<?php echo e($kw); ?>"><?php endif; ?>
                        <select name="per_page">
                            <?php foreach (array(10=>'10 条/页', 20=>'20 条/页', 50=>'50 条/页') as $v => $label): ?>
                            <option value="<?php echo $v; ?>" <?php echo $per_page === $v ? 'selected' : ''; ?>><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
                <a href="post-edit.php" class="btn">写文章</a>
            </div>

            <!-- 表格 -->
            <div class="table-wrap">
                <table class="admin-table" id="postsTable">
                    <thead>
                        <tr>
                            <th class="col-chk checkbox-col"><input type="checkbox" id="selectAll" title="全选"></th>
                            <th class="col-id">ID</th>
                            <th class="col-title">标题</th>
                            <th class="col-img">图片数</th>
                            <th class="col-status">状态</th>
                            <th class="col-date">发布时间</th>
                            <th class="col-ops">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($posts)): ?>
                            <?php foreach ($posts as $post): ?>
                            <tr data-id="<?php echo $post['id']; ?>">
                                <td class="col-chk"><input type="checkbox" class="row-check" value="<?php echo $post['id']; ?>"></td>
                                <td class="col-id"><?php echo $post['id']; ?></td>
                                <td class="col-title"><a href="post-edit.php?id=<?php echo $post['id']; ?>"><?php echo e($post['post_title'] ?: '(无标题)'); ?></a></td>
                                <td class="col-img img-count"><?php echo $post['img_count']; ?></td>
                                <td class="col-status">
                                    <?php if ($post['post_status'] == 1): ?>
                                        <span class="status-badge published">已发布</span>
                                    <?php else: ?>
                                        <span class="status-badge draft">草稿</span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-date"><?php echo e($post['post_date'] ?: $post['created_at']); ?></td>
                                <td class="col-ops">
                                    <a href="post-edit.php?id=<?php echo $post['id']; ?>" class="btn btn-secondary btn-sm">编辑</a>
                                    <button type="button" class="row-del-btn" data-id="<?php echo $post['id']; ?>">删除</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="empty-row">暂无文章，<a href="post-edit.php">立即创建</a></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- 批量操作栏（默认显示，选中数量 0 时灰色提示） -->
            <?php if (!empty($posts)): ?>
            <div class="batch-bar" id="batchBar">
                <button type="button" id="batchSelectAllBtn" class="btn btn-secondary btn-sm">全选/反选</button>
                <span class="count-info">已选 <b id="checkedCount">0</b> 篇</span>
                <button type="button" id="batchDelBtn" class="btn btn-danger btn-sm" disabled>批量删除</button>
            </div>
            <?php endif; ?>

            <!-- 分页器 -->
            <?php if ($total_pages > 1):
                pagination(array(
                    'total'      => $filtered_count,
                    'page'       => $page,
                    'per_page'   => $per_page,
                    'base_url'   => 'posts.php',
                    'add_params' => array('kw' => $kw, 'per_page' => $per_page),
                    'class'      => 'admin',
                ));
            endif; ?>
