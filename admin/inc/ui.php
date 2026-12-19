<?php
/**
 * 后台通用 UI 组件
 */

if (!defined('MEITU_ADMIN')) exit;

/**
 * Codestar Framework 原版风格开关
 *
 * 输出与 CSF switcher 字段一致的结构：
 *   <div class="csf-field-switcher">
 *     <div class="csf--switcher csf--active">
 *       <span class="csf--on">On</span><span class="csf--off">Off</span>
 *       <span class="csf--ball"></span>
 *       <input type="hidden" name="xxx" value="1">
 *     </div>
 *   </div>
 *
 * 交互由 core.js 的 .csf--switcher 事件委托处理。
 *
 * @param string $name    表单字段名
 * @param int|bool $checked 是否开启
 * @param array  $opts    text_on / text_off / label / label_on / label_off
 *                        submit_on_change / id
 * @return string HTML
 */
function csf_switch($name, $checked, $opts = array()) {
    $on  = isset($opts['text_on'])  ? $opts['text_on']  : '启用';
    $off = isset($opts['text_off']) ? $opts['text_off'] : '停用';

    $label_on  = isset($opts['label_on'])  ? $opts['label_on']  : '';
    $label_off = isset($opts['label_off']) ? $opts['label_off'] : '';
    $has_state_label = ($label_on !== '' || $label_off !== '');
    if ($has_state_label) {
        if ($label_on === '')  $label_on  = $label_off;
        if ($label_off === '') $label_off = $label_on;
        $label = $checked ? $label_on : $label_off;
    } else {
        $label = isset($opts['label']) ? $opts['label'] : '';
    }

    $submit = !empty($opts['submit_on_change']) ? ' data-submit-on-change="1"' : '';
    $state_labels = $has_state_label
        ? ' data-label-on="' . e($label_on) . '" data-label-off="' . e($label_off) . '"'
        : '';
    $id = !empty($opts['id']) ? ' id="' . e($opts['id']) . '"' : '';
    $aria_label = isset($opts['aria_label']) ? $opts['aria_label'] : '';
    $aria = $aria_label !== '' ? ' aria-label="' . e($aria_label) . '"' : '';
    $value = $checked ? '1' : '0';

    $html  = '<div class="csf-field-switcher">';
    $html .= '<div class="csf--switcher' . ($checked ? ' csf--active' : '') . '"'
           . $id . ' role="switch" aria-checked="' . ($checked ? 'true' : 'false') . '"'
           . $aria . ' tabindex="0"' . $submit . $state_labels . '>';
    $html .= '<span class="csf--on">' . e($on) . '</span>';
    $html .= '<span class="csf--off">' . e($off) . '</span>';
    $html .= '<span class="csf--ball"></span>';
    $html .= '<input type="hidden" name="' . e($name) . '" value="' . $value . '">';
    $html .= '</div>';
    if ($label !== '') {
        $html .= '<span class="csf--label">' . e($label) . '</span>';
    }
    $html .= '</div>';

    return $html;
}
