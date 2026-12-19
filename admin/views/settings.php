<?php
/**
 * 基本设置 —— 视图
 * 变量由控制器 admin/settings.php 准备：$flash $setting_groups $settings
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <?php echo $flash; ?>

            <form method="post">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="save">

                <?php foreach ($setting_groups as $group): ?>
                <div class="wp-card">
                    <div class="wp-card-head">
                        <h2><?php echo e($group['title']); ?></h2>
                        <p><?php echo e($group['desc']); ?></p>
                    </div>

                    <div class="wp-form">
                        <table class="form-table">
                            <?php foreach ($group['fields'] as $key => $field): ?>
                                <?php
                                $is_ta = ($key === 'site_statistical');
                                $is_checkbox = is_array($field) && ($field['type'] ?? '') === 'checkbox';
                                $val = $settings[$key] ?? '';
                                $label = is_array($field) ? $field['label'] : $field;
                                $hint  = is_array($field) ? ($field['hint'] ?? '') : '';
                                // checkbox 默认开启（旧库无此 key 时也视为 1）
                                ?>
                                <tr>
                                    <th scope="row"><label for="<?php echo e($key); ?>"><?php echo e($label); ?></label></th>
                                    <td>
                                        <?php if ($is_checkbox): ?>
                                            <?php echo csf_switch($key, $val === '' || $val === '1', array(
                                                'id' => $key,
                                                'aria_label' => $label,
                                                'label_on' => '已启用',
                                                'label_off' => '已停用',
                                            )); ?>
                                        <?php elseif ($is_ta): ?>
                                            <textarea id="<?php echo e($key); ?>" name="<?php echo e($key); ?>" class="large-text"><?php echo e($val); ?></textarea>
                                        <?php else: ?>
                                            <input type="text" id="<?php echo e($key); ?>" name="<?php echo e($key); ?>" value="<?php echo e($val); ?>">
                                        <?php endif; ?>
                                        <?php if ($hint): ?>
                                            <p class="description"><?php echo e($hint); ?></p>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </table>
                    </div>
                </div>
                <?php endforeach; ?>

                <p class="submit-row">
                    <button type="submit" class="button button-primary">保存所有设置</button>
                </p>
            </form>
