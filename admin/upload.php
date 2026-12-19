<?php
/**
 * 图片上传 + 文章发布统一 API
 * 被 post-edit.php（前端）、posts.php（单删）、optimize.php（扫描）调用
 *
 * 入口分支（按 action 参数）：
 *   multipart 文件上传区 ——
 *     直接 POST $_FILES['files'] → 单张/多张图片 → uploads/tmp/
 *     直接 POST $_FILES['docx'] → 提取 word/media/* → uploads/tmp/
 *   JSON 请求 ——
 *     action=publish_post      全新发布 / 存草稿
 *     action=save_draft        已有文章，跟随状态移动 tmp
 *     action=update_post       已发布文章编辑
 *     action=delete_image      删有 DB 记录的图片
 *     action=delete_tmp_file   删 tmp 预览（无 DB 记录）
 *     action=delete_post       删整文（含磁盘图）
 *
 * ⚠️ SQLite CURRENT_TIMESTAMP = UTC！所有 created_at 必须显式传 local_now()
 * ⚠️ 临时文件统一放 uploads/tmp/，发布时自动移入 uploads/YYYY/MM/DD/
 */

header('Content-Type: application/json; charset=utf-8');

// 上传前端会把非 2xx 当作 HTTP 异常而不解析 JSON，因此在 admin-core 的统一
// CSRF 拦截前做等价预检；通过后 admin-core 仍会再次校验，不降低安全性。
require_once __DIR__ . '/../func/security.php';
mt_start_session();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !empty($_SESSION['admin_user_id'])) {
    $sent_token = '';
    if (isset($_POST['_token']) && is_string($_POST['_token'])) {
        $sent_token = $_POST['_token'];
    } elseif (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $sent_token = $_SERVER['HTTP_X_CSRF_TOKEN'];
    }
    $known_token = $_SESSION['csrf_token'] ?? '';
    if ($known_token === '' || $sent_token === '' || !hash_equals($known_token, $sent_token)) {
        echo json_encode(array('success'=>false,'error'=>'页面已过期，请刷新后重试（CSRF 校验失败）'));
        exit;
    }
}

require_once __DIR__ . '/inc/admin-core.php';
require_once __DIR__ . '/inc/upload-security.php';
require_once __DIR__ . '/../func/watermark.php';
if (empty($_SESSION['admin_user_id'])) {
    echo json_encode(array('success'=>false,'error'=>'登录状态已失效，请重新登录'));
    exit;
}

$root = __DIR__ . '/../uploads';
$now = local_now();

/**
 * 把 tmp 图片移动到 uploads/YYYY/MM/DD/，并在开启水印时处理成品
 *
 * @param string $rel 相对项目根的路径（uploads/tmp/xxx.jpg）
 * @param string $date_path 目标日期目录 Y/m/d
 * @param string $subdir 目标绝对目录
 * @return string 移动后的相对路径（失败则返回原路径）
 */
function publish_image_file($rel, $date_path, $subdir) {
    if (strpos($rel, 'uploads/tmp/') !== 0) return $rel;

    $src = __DIR__ . '/../' . $rel;
    $filename = basename($rel);
    $dest = $subdir . '/' . $filename;
    $new_rel = 'uploads/' . $date_path . '/' . $filename;

    if (!is_dir($subdir)) @mkdir($subdir, 0755, true);
    if (!file_exists($src)) return $rel;

    if (@rename($src, $dest)) {
        // 水印总开关关闭时 watermark_apply 直接返回，不产生额外开销
        watermark_apply($dest);

        // 图床钩子：上传到 CDN，拿到 URL 就返回 CDN URL；失败静默降级
        if (picbed_enabled()) {
            $cdn = picbed_upload($dest);
            if ($cdn) return $cdn;
        }

        return $new_rel;
    }
    return $rel;
}

// ========== 工具：空标题处理 ==========
// 规则：
//   1. 用户明确填了非日期格式的标题 → 直接用
//   2. 旧标题是之前自动填的（等于旧 post_date 日期部分）+ post_date 变了 → 自动更新
//   3. 无标题 + post_date 在未来（预定发布）→ 用预定日期
//   4. 无标题 + 已发布 → 用 post_date
//   5. 无标题 + 草稿 → 允许空
function final_title($title, $post_date, $status, $old_post_date = '') {
    $t = trim($title);
    $d = trim($post_date);

    // 情况 2：旧标题是之前自动填的，post_date 变了 → 跟着更新
    if ($old_post_date !== '' && substr($t, 0, 10) === substr($old_post_date, 0, 10)) {
        if ($d !== '') return substr($d, 0, 10);
        return $t;  // post_date 也空了 → 保持不变
    }

    // 情况 1：用户填了非日期的标题
    if ($t !== '') return $t;

    // 情况 3
    if ($d !== '' && strtotime($d) > time() + 60) return substr($d, 0, 10);
    // 情况 4
    if ($d !== '' && intval($status) === 1) return substr($d, 0, 10);
    // 情况 5
    return '';
}

// ========== 1. multipart 上传图片 → uploads/tmp/ ==========
if (!empty($_FILES['files']['name'])) {
    $files = $_FILES['files'];
    $names = $files['name'] ?? null;
    $tmp_names = $files['tmp_name'] ?? null;
    $error_codes = $files['error'] ?? null;
    $count = is_array($names) ? count($names) : 1;

    if ($count > MEITU_UPLOAD_IMAGE_MAX_FILES) {
        echo json_encode(array('success'=>false,'error'=>'单次最多上传 '.MEITU_UPLOAD_IMAGE_MAX_FILES.' 张图片'));
        exit;
    }

    $items = array();
    for ($i = 0; $i < $count; $i++) {
        $name = is_array($names)     ? ($names[$i] ?? null)     : $names;
        $tmp  = is_array($tmp_names) ? ($tmp_names[$i] ?? null) : $tmp_names;
        $err  = is_array($error_codes) ? ($error_codes[$i] ?? null) : $error_codes;

        if (!is_string($name) || !is_string($tmp) || !is_int($err)) {
            echo json_encode(array('success'=>false,'error'=>'上传文件参数格式无效'));
            exit;
        }

        if ($err !== UPLOAD_ERR_OK || $tmp === '') {
            $upload_errors = array(
                UPLOAD_ERR_INI_SIZE   => '文件超过服务器允许的上传大小',
                UPLOAD_ERR_FORM_SIZE  => '文件超过表单允许的上传大小',
                UPLOAD_ERR_PARTIAL    => '文件只上传了一部分，请重试',
                UPLOAD_ERR_NO_FILE    => '没有选择要上传的文件',
                UPLOAD_ERR_NO_TMP_DIR => '服务器上传临时目录不可用',
                UPLOAD_ERR_CANT_WRITE => '服务器写入上传文件失败',
                UPLOAD_ERR_EXTENSION  => '上传被服务器扩展中断',
            );
            $code = is_int($err) ? $err : UPLOAD_ERR_NO_FILE;
            $message = $upload_errors[$code] ?? ('上传失败，错误码 '.$code);
            echo json_encode(array('success'=>false,'error'=>$message));
            exit;
        }

        $ext = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
        $image_error = meitu_validate_image($tmp, $ext, false, MEITU_UPLOAD_IMAGE_MAX_BYTES);
        if ($image_error !== '') {
            echo json_encode(array('success'=>false,'error'=>'第 '.($i + 1).' 个文件：'.$image_error));
            exit;
        }

        $items[] = array('tmp' => $tmp, 'ext' => $ext);
    }

    $tmpdir = $root . '/tmp';
    if (!is_dir($tmpdir) && !@mkdir($tmpdir, 0755, true)) {
        echo json_encode(array('success'=>false,'error'=>'临时上传目录不可写'));
        exit;
    }

    $urls = array();
    $moved = array();
    foreach ($items as $item) {
        $dest = meitu_random_image_path($tmpdir, $item['ext']);
        if ($dest === false || !@move_uploaded_file($item['tmp'], $dest)) {
            foreach ($moved as $path) {
                if (is_file($path)) @unlink($path);
            }
            echo json_encode(array('success'=>false,'error'=>'图片保存失败，请稍后重试'));
            exit;
        }
        $moved[] = $dest;
        $rel = 'uploads/tmp/' . basename($dest);
        $urls[] = array('url'=>$rel,'title'=>'','alt'=>'');
    }

    echo json_encode(array('success'=>true,'files'=>$urls));
    exit;
}

// ========== 2. 上传 .docx → 提取 word/media/* → uploads/tmp/ ==========
if (!empty($_FILES['docx']['name'])) {
    $name = is_string($_FILES['docx']['name']) ? $_FILES['docx']['name'] : '';
    $tmp  = is_string($_FILES['docx']['tmp_name']) ? $_FILES['docx']['tmp_name'] : '';
    $err  = $_FILES['docx']['error'];
    if ($err !== UPLOAD_ERR_OK || $tmp === '') {
        $code = is_int($err) ? $err : UPLOAD_ERR_NO_FILE;
        echo json_encode(array('success'=>false,'error'=>'上传失败，错误码 '.$code));
        exit;
    }
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($ext !== 'docx') {
        echo json_encode(array('success'=>false,'error'=>'只支持 .docx 格式。旧版 .doc 请在 Word 里另存为 .docx'));
        exit;
    }

    $result = meitu_process_docx_images($tmp, $root . '/tmp');
    if (empty($result['success'])) {
        $dbg = $result['debug'] ?? array();
        error_log('[docx-upload] 失败 file=' . $name . ' reason=' . $result['error']
            . (empty($dbg) ? '' : ' debug=' . json_encode($dbg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
        echo json_encode(array('success'=>false,'error'=>$result['error']));
        exit;
    }

    $urls = array();
    foreach ($result['names'] as $filename) {
        $rel = 'uploads/tmp/' . $filename;
        // img_title 统一空，以后需要再改
        $urls[] = array('url'=>$rel,'title'=>'','alt'=>'');
    }

    if (empty($urls)) {
        echo json_encode(array('success'=>false,'error'=>'文档里没有找到图片'));
        exit;
    }

    echo json_encode(array('success'=>true,'files'=>$urls,'message'=>'从 Word 文档提取 ' . count($urls) . ' 张图片'));
    exit;
}

// 解析请求：先试 JSON body，不行再 fallback $_POST（支持 form-urlencoded）
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST ?: array();
}

// ========== 3. publish_post（全新发布 / 全新存草稿） ==========
if ($input['action'] === 'publish_post') {
    $post_title = trim($input['post_title'] ?? '');
    $post_date  = trim($input['post_date'] ?? '');
    $status     = intval($input['post_status'] ?? 1);
    if ($post_date === '') $post_date = $now;
    $title = final_title($post_title, $post_date, $status);

    // 未来时间强制转为草稿（定时发布）
    if ($status === 1 && strtotime($post_date) > time() + 60) {
        $status = 0;
    }

    db_exec("INSERT INTO meitu_posts (post_title, post_status, post_date, created_at) VALUES (?, ?, ?, ?)",
        array($title, $status, $post_date, $now));
    $pid = db_last_id();

    $date_path = date('Y/m/d');
    $subdir = $root . '/' . $date_path;
    $files = $input['new_files'] ?? array();
    $sort = 0;
    foreach ($files as $f) {
        $rel = $f['url'];
        if ($status == 1 && strpos($rel, 'uploads/tmp/') === 0) {
            $rel = publish_image_file($rel, $date_path, $subdir);
        }
        db_exec("INSERT INTO meitu_images (post_id, img_url, img_title, img_alt, img_sort, created_at) VALUES (?, ?, ?, ?, ?, ?)",
            array($pid, $rel, $f['title'] ?? '', $f['alt'] ?? '', $sort++, $now));
    }

    $label = $status == 1 ? '发布成功' : '草稿已保存';
    echo json_encode(array('success'=>true,'post_id'=>$pid,'message'=>$label . '（' . $sort . ' 张图）'));
    exit;
}

// ========== 4. save_draft（已有文章，跟随状态移动 tmp） ==========
if ($input['action'] === 'save_draft') {
    $pid        = intval($input['post_id'] ?? 0);
    $post_title = trim($input['post_title'] ?? '');
    $post_date  = trim($input['post_date'] ?? '');
    $status     = intval($input['post_status'] ?? 0);
    if (!$pid) { echo json_encode(array('success'=>false,'error'=>'缺少 post_id')); exit; }

    // 查旧记录，用来判断标题是否是之前自动填的
    $old = db_fetch("SELECT post_date, post_title FROM meitu_posts WHERE id = ?", array($pid));
    $old_post_date = $old ? $old['post_date'] : '';
    $old_post_title = $old ? $old['post_title'] : '';

    if ($post_date === '') $post_date = $now;
    $title = final_title($post_title, $post_date, $status, $old_post_date);

    // 未来时间强制草稿
    if ($status === 1 && strtotime($post_date) > time() + 60) $status = 0;

    db_exec("UPDATE meitu_posts SET post_title=?, post_status=?, post_date=? WHERE id=?",
        array($title, $status, $post_date, $pid));

    $date_path = date('Y/m/d');
    $subdir = $root . '/' . $date_path;

    // 如果改成已发布 → DB 里已关联的 tmp 也移动
    if ($status == 1) {
        $existing_tmp = db_query("SELECT id, img_url FROM meitu_images WHERE post_id = $pid AND img_url LIKE 'uploads/tmp/%'");
        if (!empty($existing_tmp) && !is_dir($subdir)) @mkdir($subdir, 0755, true);
        foreach ($existing_tmp as $img) {
            $new_rel = publish_image_file($img['img_url'], $date_path, $subdir);
            db_exec("UPDATE meitu_images SET img_url=? WHERE id=?", array($new_rel, $img['id']));
        }
    }

    // 追加新上传的文件（去重）
    $files = $input['new_files'] ?? array();
    $added = 0;
    if (!empty($files)) {
        if ($status == 1 && !is_dir($subdir)) @mkdir($subdir, 0755, true);
        $existing = db()->query("SELECT img_url FROM meitu_images WHERE post_id = $pid")->fetchAll(PDO::FETCH_COLUMN);
        $existing = array_flip($existing);
        $sort = (int)db()->query("SELECT COUNT(*) FROM meitu_images WHERE post_id = $pid")->fetchColumn();
        foreach ($files as $f) {
            if (isset($existing[$f['url']])) continue;
            $rel = $f['url'];
            if ($status == 1 && strpos($rel, 'uploads/tmp/') === 0) {
                $rel = publish_image_file($rel, $date_path, $subdir);
            }
            db_exec("INSERT INTO meitu_images (post_id, img_url, img_title, img_alt, img_sort, created_at) VALUES (?, ?, ?, ?, ?, ?)",
                array($pid, $rel, $f['title'] ?? '', $f['alt'] ?? '', $sort++, $now));
            $added++;
        }
    }

    echo json_encode(array('success'=>true,'post_id'=>$pid,'message'=>($status==1?'已发布':'草稿已保存') . ($added>0?'（新增 '.$added.' 张）':'')));
    exit;
}

// ========== 5. update_post（编辑已发布文章） ==========
if ($input['action'] === 'update_post') {
    $pid        = intval($input['post_id'] ?? 0);
    $post_title = trim($input['post_title'] ?? '');
    $post_date  = trim($input['post_date'] ?? '');
    if (!$pid) { echo json_encode(array('success'=>false,'error'=>'文章不存在')); exit; }

    // 查旧记录
    $old = db_fetch("SELECT post_date FROM meitu_posts WHERE id = ?", array($pid));
    $old_post_date = $old ? $old['post_date'] : '';

    if ($post_date === '') $post_date = $now;

    $status = 1;
    if (strtotime($post_date) > time() + 60) $status = 0;

    $title = final_title($post_title, $post_date, $status, $old_post_date);

    db_exec("UPDATE meitu_posts SET post_title=?, post_date=?, post_status=? WHERE id=?", array($title, $post_date, $status, $pid));

    $date_path = date('Y/m/d');
    $subdir = $root . '/' . $date_path;
    $files = $input['new_files'] ?? array();
    $added = 0;
    if (!empty($files)) {
        if (!is_dir($subdir)) @mkdir($subdir, 0755, true);
        $existing = db()->query("SELECT img_url FROM meitu_images WHERE post_id = $pid")->fetchAll(PDO::FETCH_COLUMN);
        $existing = array_flip($existing);
        $sort = (int)db()->query("SELECT COUNT(*) FROM meitu_images WHERE post_id = $pid")->fetchColumn();
        foreach ($files as $f) {
            if (isset($existing[$f['url']])) continue;
            $rel = $f['url'];
            if (strpos($rel, 'uploads/tmp/') === 0) {
                $rel = publish_image_file($rel, $date_path, $subdir);
            }
            db_exec("INSERT INTO meitu_images (post_id, img_url, img_title, img_alt, img_sort, created_at) VALUES (?, ?, ?, ?, ?, ?)",
                array($pid, $rel, $f['title'] ?? '', $f['alt'] ?? '', $sort++, $now));
            $added++;
        }
    }

    echo json_encode(array('success'=>true,'post_id'=>$pid,'message'=>'更新成功'.($added>0?'（新增 '.$added.' 张）':'')));
    exit;
}

// ========== 6. delete_image（删有 DB 记录的图片） ==========
if ($input['action'] === 'delete_image') {
    $img_id = intval($input['img_id'] ?? 0);
    if (!$img_id) { echo json_encode(array('success'=>false,'error'=>'缺少 img_id')); exit; }
    $img = db_fetch("SELECT img_url, post_id FROM meitu_images WHERE id = ?", array($img_id));
    if ($img) {
        db_exec("DELETE FROM meitu_images WHERE id = ?", array($img_id));
        $file = __DIR__ . '/../' . $img['img_url'];
        if (strpos($img['img_url'],'uploads/')===0 && file_exists($file)) @unlink($file);
        $remaining = (int)db()->query("SELECT COUNT(*) FROM meitu_images WHERE post_id = ".intval($img['post_id']))->fetchColumn();
        echo json_encode(array('success'=>true,'remaining'=>$remaining));
    } else { echo json_encode(array('success'=>false,'error'=>'图片不存在')); }
    exit;
}

// ========== 6-b. batch_delete（批量删除：有 DB 记录 + tmp 无记录 都支持） ==========
if ($input['action'] === 'batch_delete') {
    // 新格式：items=[{id, path}, ...]
    // 兼容旧格式：img_ids=[id1, id2, ...]
    $items = $input['items'] ?? array();
    if (empty($items) && !empty($input['img_ids'])) {
        // 旧格式 fallback — 只传了 id，没 path，先查出来
        foreach ($input['img_ids'] as $id) {
            $id = intval($id);
            if (!$id) continue;
            $row = db_fetch("SELECT img_url FROM meitu_images WHERE id = ?", array($id));
            if ($row) $items[] = array('id' => $id, 'path' => $row['img_url']);
        }
    }

    if (empty($items)) { echo json_encode(array('success'=>false,'error'=>'无可删除项')); exit; }

    $deleted = 0;
    foreach ($items as $it) {
        $id   = intval($it['id'] ?? 0);
        $path = trim($it['path'] ?? '');

        // 有 DB 记录 → 删记录
        if ($id > 0) {
            $img = db_fetch("SELECT img_url FROM meitu_images WHERE id = ?", array($id));
            if ($img) {
                db_exec("DELETE FROM meitu_images WHERE id = ?", array($id));
                $path = $img['img_url']; // 用 DB 里的真实 path 覆盖
            }
        }

        // 删磁盘文件（只要是 uploads/ 下的本地文件都删）
        if ($path !== '' && strpos($path, 'uploads/') === 0) {
            $file = __DIR__ . '/../' . $path;
            if (file_exists($file)) {
                @unlink($file);
            }
        }

        $deleted++;
    }
    echo json_encode(array('success'=>true,'deleted'=>$deleted));
    exit;
}

// ========== 7. delete_tmp_file（删还没发布的 tmp 文件，没 DB 记录） ==========
if ($input['action'] === 'delete_tmp_file') {
    $url = trim($input['img_url'] ?? '');
    if (empty($url) || strpos($url, 'uploads/tmp/') !== 0) { echo json_encode(array('success'=>false,'error'=>'非法路径')); exit; }
    $file = __DIR__ . '/../' . $url;
    if (file_exists($file)) @unlink($file);
    echo json_encode(array('success'=>true));
    exit;
}

// ========== 7. delete_post ==========
if ($input['action'] === 'delete_post') {
    $post_id = intval($input['post_id'] ?? 0);
    if (!$post_id) { echo json_encode(array('success'=>false,'error'=>'缺少 post_id')); exit; }
    $imgs = db_query("SELECT img_url FROM meitu_images WHERE post_id = ?", array($post_id));
    foreach ($imgs as $img) {
        $file = __DIR__ . '/../' . $img['img_url'];
        if (strpos($img['img_url'],'uploads/')===0 && file_exists($file)) @unlink($file);
    }
    db_exec("DELETE FROM meitu_images WHERE post_id = ?", array($post_id));
    db_exec("DELETE FROM meitu_posts WHERE id = ?", array($post_id));
    echo json_encode(array('success'=>true,'deleted_files'=>count($imgs)));
    exit;
}

echo json_encode(array('success'=>false,'error'=>'无有效 action'));
