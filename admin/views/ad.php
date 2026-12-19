<?php
/**
 * 广告管理 —— 视图
 * 变量由控制器 admin/ad.php 准备：$flash $edit_ad $banner_ads $insert_ads
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <?php echo $flash; ?>

            <div class="wp-cards-wrap">

                <?php
                $sections = array(
                    'banner' => array(
                        'title' => '顶部横幅广告',
                        'desc'  => '显示在首页顶部导航下方，建议尺寸 1200×180',
                        'ads'   => $banner_ads,
                    ),
                    'insert' => array(
                        'title' => '瀑布流插入广告',
                        'desc'  => '间隔插入美图中间，建议尺寸 400×400',
                        'ads'   => $insert_ads,
                    ),
                );
                foreach ($sections as $pos => $sec):
                    $is_editing = ($edit_ad && $edit_ad['ad_position'] === $pos);
                    $f_id = $is_editing ? $edit_ad['id'] : 0;
                    $f_adid = $is_editing ? $edit_ad['ad_id'] : '';
                    $f_img = $is_editing ? $edit_ad['ad_img'] : '';
                    $f_url = $is_editing ? $edit_ad['ad_url'] : '';
                    $f_sort = $is_editing ? $edit_ad['ad_sort'] : 0;
                    $f_status = $is_editing ? $edit_ad['ad_status'] : 0;
                ?>

                <div class="wp-card">
                    <div class="wp-card-head">
                        <h2><?php echo $sec['title']; ?></h2>
                        <p><?php echo $sec['desc']; ?></p>
                        <span class="wp-card-count">共 <?php echo count($sec['ads']); ?> 条</span>
                    </div>

                    <!-- 表单 -->
                    <form method="post" class="wp-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="id" value="<?php echo $f_id; ?>">
                        <input type="hidden" name="ad_position" value="<?php echo $pos; ?>">

                        <table class="form-table">
                            <tr>
                                <th scope="row"><label for="ad-<?php echo $pos; ?>-adid">唯一标识</label></th>
                                <td>
                                    <input type="text" id="ad-<?php echo $pos; ?>-adid" name="ad_id"
                                           value="<?php echo e($f_adid); ?>"
                                           placeholder="留空则自动使用 ID" class="regular-text">
                                    <p class="description">可留空！用于程序识别该广告位</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ad-<?php echo $pos; ?>-img">广告图片</label></th>
                                <td>
                                    <input type="text" id="ad-<?php echo $pos; ?>-img" name="ad_img"
                                           value="<?php echo e($f_img); ?>" required class="regular-text"
                                           placeholder="https://...">
                                    <p class="description">必填！填写图片完整 URL 地址</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ad-<?php echo $pos; ?>-url">跳转链接</label></th>
                                <td>
                                    <input type="text" id="ad-<?php echo $pos; ?>-url" name="ad_url"
                                           value="<?php echo e($f_url); ?>" class="regular-text"
                                           placeholder="https://...">
                                    <p class="description">选填！点击广告后跳转的网址，需包含 https://</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="ad-<?php echo $pos; ?>-sort">排序</label></th>
                                <td>
                                    <input type="text" id="ad-<?php echo $pos; ?>-sort" name="ad_sort"
                                           value="<?php echo $f_sort; ?>" class="small-text">
                                    <p class="description">值越小越靠前，留空或 0 表示不排序</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">功能开关</th>
                                <td>
                                    <?php echo csf_switch('ad_status', $f_status == 1, array(
                                        'aria_label' => '功能开关',
                                        'label_on' => '已启用',
                                        'label_off' => '已关闭',
                                    )); ?>
                                </td>
                            </tr>
                        </table>

                        <p class="submit-row">
                            <button type="submit" class="button button-primary">
                                <?php echo $is_editing ? '保存修改' : '发布广告'; ?>
                            </button>
                            <?php if ($is_editing): ?>
                            <a href="ad.php" class="button button-secondary">取消编辑</a>
                            <?php endif; ?>
                        </p>
                    </form>

                    <!-- 列表 -->
                    <?php if (!empty($sec['ads'])): ?>
                    <table class="ad-list-table wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th class="col-preview">预览</th>
                                <th class="col-adid">标识</th>
                                <th class="col-img">图片地址</th>
                                <th class="col-sort">排序</th>
                                <th class="col-status">状态</th>
                                <th class="col-ops">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sec['ads'] as $ad):
                                $on = $ad['ad_status'] == 1;
                            ?>
                            <tr>
                                <td class="col-preview">
                                    <img src="<?php echo e($ad['ad_img']); ?>" alt="" data-hide-on-error>
                                </td>
                                <td class="col-adid"><?php echo e($ad['ad_id'] ?: '(空)'); ?></td>
                                <td class="col-img" title="<?php echo e($ad['ad_img']); ?>"><?php echo e($ad['ad_img']); ?></td>
                                <td class="col-sort"><?php echo $ad['ad_sort']; ?></td>
                                <td class="col-status">
                                    <form method="post" class="inline-toggle-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?php echo $ad['id']; ?>">
                                        <?php echo csf_switch('ad_status', $on, array(
                                            'submit_on_change' => true,
                                        )); ?>
                                    </form>
                                </td>
                                <td class="col-ops">
                                    <a href="ad.php?edit=<?php echo $ad['id']; ?>" class="row-action">编辑</a>
                                    <span class="row-sep">|</span>
                                    <button type="button" class="row-action row-del" data-id="<?php echo $ad['id']; ?>">删除</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <p class="ad-empty">暂无广告，在上方添加一条吧</p>
                    <?php endif; ?>
                </div>

                <?php endforeach; ?>

            </div>
