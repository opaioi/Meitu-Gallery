<?php
/**
 * 仪表盘 —— 视图
 * 变量由控制器 admin/dashboard.php 准备：
 *   $greeting $nickname $last_login $os_name $server_soft $php_ver $db_driver
 *   $post_max $upload_max $allow_url_fopen $safe_mode $max_exec $memory_limit $client_ip
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <!-- ===== 欢迎卡 ===== -->
            <div class="welcome-card">
                <h2><?php echo e($greeting); ?>，<?php echo e($nickname); ?>！</h2>
                <p>欢迎回到美图库后台，祝您工作愉快 <i class="iconfont icon-hello"></i></p>
            </div>

            <?php if (!empty($missing_fileinfo)): ?>
            <!-- fileinfo 扩展告警 -->
            <div class="notice-banner" style="background:#fff3cd;border-color:#ffc107;color:#856404;">
                <i class="iconfont icon-warn" style="color:#d97706;"></i>
                <span><b>请在 PHP 扩展管理里勾选 fileinfo 并重启 PHP 服务；否则图片上传时可能被拒绝。</span>
            </div>
            <?php endif; ?>

            <!-- ===== 广告插件提醒 ===== -->
            <div class="notice-banner">
                <i class="iconfont icon-info"></i>
                <span>
                    检测到浏览器广告拦截插件可能影响后台页面加载（CSS/JS 资源含 <code>ad</code> 片段）及前台广告展示。
                    建议将本站域名加入插件白名单，或临时关闭插件后访问。
                </span>
            </div>

            <!-- ===== 2. 功能入口（三栏，仿 WP 仪表盘） ===== -->
            <div class="feature-grid">
                <!-- 左：写文章 -->
                <a href="post-edit.php" class="feature-card">
                    <div class="feature-icon purple"><i class="iconfont icon-fabu"></i></div>
                    <h3>发布新图集</h3>
                    <p>拖拽上传图片，或从 Word 文档批量提取，快速发布一篇新图集。</p>
                    <span class="feature-link"><span>开始写作</span> <i class="iconfont icon-right"></i></span>
                </a>

                <!-- 中：系统设置 -->
                <a href="settings.php" class="feature-card">
                    <div class="feature-icon blue"><i class="iconfont icon-setting"></i></div>
                    <h3>定制站点</h3>
                    <p>配置列表每页篇数、页脚版权、SEO 标题描述等，轻松打造独特风格。</p>
                    <span class="feature-link"><span>进入设置</span> <i class="iconfont icon-right"></i></span>
                </a>

                <!-- 右：查看前台 -->
                <a href="../index.php" target="_blank" class="feature-card">
                    <div class="feature-icon green"><i class="iconfont icon-xiaoguo"></i></div>
                    <h3>预览效果</h3>
                    <p>新窗口打开前台站点，实时查看文章发布、广告展示是否符合预期。</p>
                    <span class="feature-link"><span>打开前台</span> <i class="iconfont icon-right"></i></span>
                </a>
            </div>

            <!-- ===== 3. 服务器信息 ===== -->
            <div class="info-card">
                <h4><i class="iconfont icon-computer"></i> 服务器信息
                    <?php if ($last_login): ?>
                    <span class="header-meta">上次登录 <?php echo e($last_login); ?></span>
                    <?php endif; ?>
                </h4>
                <div class="info-grid">
                    <div class="info-col">
                        <div class="info-row"><span>操作系统</span><b><?php echo e($os_name); ?></b></div>
                        <div class="info-row"><span>Web Server</span><b><?php echo e($server_soft ?: '—'); ?></b></div>
                        <div class="info-row"><span>PHP</span><b class="good"><?php echo e($php_ver); ?></b></div>
                        <div class="info-row"><span>数据库</span><b><?php echo e($db_driver); ?></b></div>
                        <div class="info-row"><span>时区</span><b class="good"><?php echo e(date_default_timezone_get()); ?></b></div>
                        <div class="info-row"><span>客户端 IP</span><b><?php echo e($client_ip); ?></b></div>
                    </div>
                    <div class="info-col">
                        <div class="info-row"><span>最大 POST</span><b><?php echo e($post_max); ?></b></div>
                        <div class="info-row"><span>最大上传</span><b><?php echo e($upload_max); ?></b></div>
                        <div class="info-row"><span>允许远程 URL</span><b><?php echo $allow_url_fopen; ?></b></div>
                        <div class="info-row"><span>安全模式</span><b><?php echo $safe_mode; ?></b></div>
                        <div class="info-row"><span>最长执行时间</span><b><?php echo e($max_exec); ?></b></div>
                        <div class="info-row"><span>内存上限</span><b><?php echo e($memory_limit); ?></b></div>
                    </div>
                </div>
            </div>
