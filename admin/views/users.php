<?php
/**
 * 用户管理 —— 视图
 * 变量由控制器 admin/users.php 准备：$flash $current_user
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <?php echo $flash; ?>

            <p class="ext-back-link"><a href="extend.php" class="button button-secondary button-sm">← 返回功能扩展</a></p>

            <!-- 基本资料 -->
            <div class="wp-card">
                <div class="wp-card-head">
                    <h2>基本资料</h2>
                    <p>管理员账号的昵称和邮箱可以在这里修改</p>
                </div>

                <form method="post" class="wp-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="update_profile">

                    <table class="form-table">
                        <tr>
                            <th scope="row"><label>用户名</label></th>
                            <td>
                                <input type="text" class="regular-text"
                                       value="<?php echo e($current_user['username']); ?>" disabled>
                                <p class="description">用户名不可修改，作为登录标识</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="nickname">昵称</label></th>
                            <td>
                                <input type="text" id="nickname" name="nickname" class="regular-text"
                                       value="<?php echo e($current_user['nickname']); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label>邮箱</label></th>
                            <td>
                                <input type="email" id="email" name="email" class="regular-text"
                                       value="<?php echo e($current_user['email']); ?>">
                            </td>
                        </tr>

                    </table>

                    <p class="submit-row">
                        <button type="submit" class="button button-primary">保存资料</button>
                    </p>
                </form>
            </div>

            <!-- 修改密码 -->
            <div class="wp-card">
                <div class="wp-card-head">
                    <h2>修改密码</h2>
                    <p>直接输入新密码即可，无需验证旧密码</p>
                </div>

                <form method="post" class="wp-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="change_password">

                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="new-password">新密码</label></th>
                            <td>
                                <input type="password" id="new-password" name="new_password"
                                       class="regular-text" required minlength="6"
                                       placeholder="至少 6 位">
                                <p class="description">建议使用字母、数字混合，避免过于简单</p>
                            </td>
                        </tr>
                    </table>

                    <p class="submit-row">
                        <button type="submit" class="button button-primary">修改密码</button>
                    </p>
                </form>
            </div>
