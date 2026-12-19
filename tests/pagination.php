<?php
/**
 * 多页列表 SEO / 路由回归（CLI only，使用临时数据库副本）。
 *
 * 不会写入真实 data/database.db：
 *   1. 复制真实 SQLite 文件到 data/cache/pagination-test.db（缓存目录禁止 Web 访问）；
 *   2. 在副本中复制出 18 篇已发布文章；
 *   3. 把每页数量固定为 6，形成 3 页；
 *   4. 通过子进程包含 list.php，分别检查第 1/2/3 页和越界页；
 *   5. 结束后删除副本及 WAL/SHM。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('404 Not Found');
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);
$source = $root . '/data/database.db';
$test_db = $root . '/data/cache/pagination-test.db';
$failures = 0;

function pagination_check($condition, $label, $detail = '') {
    global $failures;
    if ($condition) {
        echo "[PASS] {$label}\n";
    } else {
        $failures++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

if (!is_file($source)) {
    fwrite(STDERR, "真实数据库不存在，无法制作副本：{$source}\n");
    exit(1);
}

foreach (array('', '-wal', '-shm', '-journal') as $suffix) {
    @unlink($test_db . $suffix);
}
if (!copy($source, $test_db)) {
    fwrite(STDERR, "无法复制数据库到 {$test_db}\n");
    exit(1);
}

try {
    $pdo = new PDO('sqlite:' . $test_db);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("PRAGMA journal_mode=DELETE");

    $template = $pdo->query("SELECT id, post_title, post_status, created_at, post_date FROM meitu_posts WHERE post_status = 1 ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if (!$template) {
        // 没有文章时构造最小记录；列表不要求有图片。
        $now = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("INSERT INTO meitu_posts (post_title, post_status, created_at, post_date) VALUES (?, 1, ?, ?)");
        for ($i = 1; $i <= 18; $i++) {
            $stmt->execute(array('分页测试文章 ' . $i, $now, $now));
        }
    } else {
        $stmt = $pdo->prepare("INSERT INTO meitu_posts (post_title, post_status, created_at, post_date) VALUES (?, 1, ?, ?)");
        for ($i = 1; $i < 18; $i++) {
            $stmt->execute(array(
                '分页测试文章 ' . $i,
                $template['created_at'],
                date('Y-m-d H:i:s', strtotime($template['post_date'] . ' -' . $i . ' minutes')),
            ));
        }
    }

    // my_option 对数字 JSON 的解析取决于现有存储格式；直接写标量 JSON 6。
    $pdo->prepare("INSERT INTO meitu_options (opt_key, opt_value, opt_desc) VALUES ('meitu_page_size', '6', 'pagination test') ON CONFLICT(opt_key) DO UPDATE SET opt_value = '6'")->execute();
    $pdo = null;

    $renderer = $root . '/tests/_render_list_copy.php';
    $php = PHP_BINARY;
    $cases = array(
        1 => array('/list', 200, '', '/list/page/2'),
        2 => array('/list/page/2', 200, '/list', '/list/page/3'),
        3 => array('/list/page/3', 200, '/list/page/2', ''),
        9 => array('/list/page/9', 404, '', ''),
    );

    foreach ($cases as $page => $case) {
        list($path, $expected_status, $expected_prev, $expected_next) = $case;
        $command = escapeshellarg($php) . ' ' . escapeshellarg($renderer)
            . ' ' . escapeshellarg($test_db) . ' ' . escapeshellarg($path);
        $output = shell_exec($command . ' 2>&1');
        $data = json_decode((string) $output, true);
        if (!is_array($data)) {
            pagination_check(false, "第 {$page} 页渲染返回 JSON", substr((string) $output, 0, 500));
            continue;
        }

        pagination_check($data['status'] === $expected_status, "第 {$page} 页状态码", "actual={$data['status']}");
        if ($expected_status === 200) {
            pagination_check(strpos($data['title'], $page > 1 ? "第 {$page} 页" : '全部图集') !== false, "第 {$page} 页 title 正确", $data['title']);
            pagination_check($data['canonical'] !== '', "第 {$page} 页有 canonical");
            pagination_check($data['prev'] === $expected_prev, "第 {$page} 页 prev 正确", "actual={$data['prev']}, expected={$expected_prev}");
            pagination_check($data['next'] === $expected_next, "第 {$page} 页 next 正确", "actual={$data['next']}, expected={$expected_next}");
            pagination_check($data['h1'] === 1, "第 {$page} 页恰好一个 h1", (string) $data['h1']);
        } else {
            pagination_check($data['noindex'] === true, '越界页 noindex');
            pagination_check($data['prev'] === '' && $data['next'] === '', '越界页不输出 prev/next');
        }
    }
} catch (Throwable $e) {
    pagination_check(false, '临时数据库分页测试执行', $e->getMessage());
} finally {
    @unlink($test_db);
    @unlink($test_db . '-wal');
    @unlink($test_db . '-shm');
    @unlink($test_db . '-journal');
}

echo "\nFailures: {$failures}\n";
exit($failures ? 1 : 0);
