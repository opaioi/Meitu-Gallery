<?php
/**
 * 功能扩展 —— 视图
 * 变量由控制器 admin/extend.php 准备：
 *   $flash  $api_external  $maintenance_on  $exec_time_on  $health_card_description
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <?php if ($flash): ?><div class="flash flash-success"><?php echo e($flash); ?></div><?php endif; ?>

            <!-- ========== 独立功能页面 ========== -->
            <div class="wp-card">
                <div class="wp-card-head">
                    <h2>功能管理</h2>
                    <p>点击进入各模块的独立设置页面</p>
                    <span class="wp-card-count">6 个模块</span>
                </div>
                <div class="wp-form ext-grid-wrap">
                    <div class="ext-grid">

                        <!-- ========== 图片水印 ========== -->
                        <div class="ext-card">
                            <div class="ext-icon"><i class="iconfont icon-qushuiyin"></i></div>
                            <div class="ext-body">
                                <h3>图片水印</h3>
                                <p>开启后新发布的图片自动添加文字或 PNG 水印，支持九宫格定位、透明度、尺寸过滤。</p>
                            </div>
                            <a href="watermark.php" class="button button-secondary ext-card-link">水印设置 →</a>
                        </div>

                        <!-- ========== 用户管理 ========== -->
                        <div class="ext-card">
                            <div class="ext-icon"><i class="iconfont icon-user1"></i></div>
                            <div class="ext-body">
                                <h3>用户管理</h3>
                                <p>修改管理员昵称、邮箱，以及登录密码。</p>
                            </div>
                            <a href="users.php" class="button button-secondary ext-card-link">用户资料 →</a>
                        </div>

                        <!-- ========== 站点健康 ========== -->
                        <div class="ext-card">
                            <div class="ext-icon"><i class="iconfont icon-jiankang"></i></div>
                            <div class="ext-body">
                                <h3>站点健康</h3>
                                <p><?php echo e($health_card_description); ?></p>
                            </div>
                            <a href="health.php" class="button button-secondary ext-card-link">查看健康状态 →</a>
                        </div>

                        <!-- ========== 数据库备份 ========== -->
                        <div class="ext-card">
                            <div class="ext-icon"><i class="iconfont icon-beifen"></i></div>
                            <div class="ext-body">
                                <h3>数据库备份</h3>
                                <p>立即创建完整备份、查看下载历史。每周自动 1 份，统一保留最新 20 份。</p>
                            </div>
                            <a href="backups.php" class="button button-secondary ext-card-link">备份管理 →</a>
                        </div>

                        <!-- ========== 图床对接 ========== -->
                        <div class="ext-card">
                            <div class="ext-icon"><i class="iconfont icon-tupian"></i></div>
                            <div class="ext-body">
                                <h3>图床对接</h3>
                                <p>将图片自动同步到 Telegraph / SM.MS / OSS 等 CDN，支持发布时自动上传与存量一键迁移。</p>
                            </div>
                            <a href="imgbed.php" class="button button-secondary ext-card-link">图床管理 →</a>
                        </div>

                        <!-- ========== 日志管理 ========== -->
                        <div class="ext-card">
                            <div class="ext-icon"><i class="iconfont icon-rizhi"></i></div>
                            <div class="ext-body">
                                <h3>日志管理</h3>
                                <p>查看管理员操作与登录日志，支持按日期筛选。</p>
                            </div>
                            <a href="logs.php" class="button button-secondary ext-card-link">日志管理 →</a>
                        </div>

                    </div>
                </div>
            </div>

            <!-- ========== 快捷开关 ========== -->
            <div class="wp-card">
                <div class="wp-card-head">
                    <h2>运行开关</h2>
                    <p>常用运行参数，就地切换、保存即生效</p>
                    <span class="wp-card-count">3 项</span>
                </div>
                <div class="wp-form ext-grid-wrap">
                    <div class="ext-grid">

                        <!-- ========== 维护模式 ========== -->
                        <div class="ext-card">
                            <div class="ext-icon"><i class="iconfont icon-weihu"></i></div>
                            <div class="ext-body">
                                <h3>维护模式</h3>
                                <p>开启后前台所有页面与公开 API 返回 503 维护提示，后台管理不受影响。</p>
                            </div>
                            <form method="post" class="ext-card-form">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="save_maintenance">
                                <div class="ext-card-switch-row">
                                    <?php echo csf_switch('maintenance_mode', $maintenance_on, array(
                                        'id' => 'maintenanceMode',
                                        'aria_label' => '开启维护模式',
                                        'text_on' => '维护中',
                                        'text_off' => '正常',
                                        'label_on' => '已开启',
                                        'label_off' => '已关闭',
                                    )); ?>
                                    <button type="submit" class="button button-primary">保存</button>
                                </div>
                            </form>
                        </div>

                        <!-- ========== 公开 API ========== -->
                        <div class="ext-card">
                            <div class="ext-icon"><i class="iconfont icon-API"></i></div>
                            <div class="ext-body">
                                <h3>公开 API</h3>
                                <p>关闭后仅限本站前端页面调用，跨站请求与直接访问会被拒绝（返回 403）。</p>
                            </div>
                            <form method="post" class="ext-card-form">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="save_api">
                                <div class="ext-card-switch-row">
                                    <?php echo csf_switch('api_external_enabled', $api_external, array(
                                        'id' => 'apiExternalEnabled',
                                        'aria_label' => '允许外部调用 API',
                                        'text_on' => '开放',
                                        'text_off' => '受限',
                                        'label_on' => '已开放',
                                        'label_off' => '已受限',
                                    )); ?>
                                    <button type="submit" class="button button-primary">保存</button>
                                </div>
                            </form>
                        </div>

                        <!-- ========== 运行时间 ========== -->
                        <div class="ext-card">
                            <div class="ext-icon"><i class="iconfont icon-time"></i></div>
                            <div class="ext-body">
                                <h3>页面运行时间</h3>
                                <p>开启后前台页脚与后台右下角显示页面生成耗时（毫秒），API 响应头输出 X-Response-Time。</p>
                            </div>
                            <form method="post" class="ext-card-form">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="save_exec_time">
                                <div class="ext-card-switch-row">
                                    <?php echo csf_switch('exec_time_enabled', $exec_time_on, array(
                                        'id' => 'execTimeEnabled',
                                        'aria_label' => '显示页面运行时间',
                                        'text_on' => '显示',
                                        'text_off' => '隐藏',
                                        'label_on' => '已显示',
                                        'label_off' => '已隐藏',
                                    )); ?>
                                    <button type="submit" class="button button-primary">保存</button>
                                </div>
                            </form>
                        </div>

                        <!-- ========== 更多扩展（占位卡） ========== -->
                        <div class="ext-card ext-card-more">
                            <div class="ext-icon"><i class="iconfont icon-extend"></i></div>
                            <div class="ext-body">
                                <h3>更多扩展</h3>
                                <p>自动同步、第三方 API 等新模块可在此继续追加。</p>
                            </div>
                            <span class="button disabled">敬请期待</span>
                        </div>

                    </div>
                </div>
            </div>
