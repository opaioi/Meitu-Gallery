<?php
/**
 * 站点健康 —— 只读检查、管理员日志与备份下载入口
 *
 * 控制器负责采集状态；视图位于 admin/views/health.php。
 * 本页不修复环境、不创建或删除备份，也不执行数据库维护操作。
 */

// 先于后台引导建立只读连接：标准 db() 会切换 WAL 并尝试补齐索引，
// 健康页不应因“检查”而改变数据库结构或日志模式。
require_once __DIR__ . '/../func/db.php';
if (!($pdo instanceof PDO) && is_file($db_config['file'])) {
    try {
        $health_pdo_options = array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        );
        if (defined('PDO::SQLITE_ATTR_OPEN_FLAGS') && defined('PDO::SQLITE_OPEN_READONLY')) {
            $health_pdo_options[PDO::SQLITE_ATTR_OPEN_FLAGS] = PDO::SQLITE_OPEN_READONLY;
        }
        $pdo = new PDO('sqlite:' . $db_config['file'], null, null, $health_pdo_options);
        $pdo->exec('PRAGMA query_only = ON');
    } catch (Throwable $e) {
        $pdo = null;
    }
}

require_once __DIR__ . '/inc/admin-core.php';
require_once __DIR__ . '/../func/backup.php';
admin_require_login();

// ========== 是否触发检查 ==========
$health_ran = false;
if ((($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') && ($_POST['action'] ?? '') === 'run_health_check') {
    csrf_check();
    $health_ran = true;
}

/**
 * 追加一项检查结果。
 * status：ok / warning / error。
 */
function mt_health_add_check(&$checks, $group, $name, $status, $value, $advice) {
    $checks[$group][] = array(
        'name'   => (string) $name,
        'status' => (string) $status,
        'value'  => (string) $value,
        'advice' => (string) $advice,
    );
}

/**
 * 将 PHP 的容量配置转换为字节；无法解析时返回 null，-1 保持为 -1。
 */
function mt_health_ini_bytes($value) {
    $value = trim((string) $value);
    if ($value === '') return null;
    if ($value === '-1') return -1;
    if (!preg_match('/^(\d+(?:\.\d+)?)\s*([KMG])?$/i', $value, $matches)) {
        return null;
    }

    $bytes = (float) $matches[1];
    $unit = strtoupper($matches[2] ?? '');
    if ($unit === 'K') $bytes *= 1024;
    elseif ($unit === 'M') $bytes *= 1024 * 1024;
    elseif ($unit === 'G') $bytes *= 1024 * 1024 * 1024;
    return (int) round($bytes);
}

/**
 * 日志字段可能被外部改写，展示前统一转为安全字符串，避免数组触发 Notice。
 */
function mt_health_log_text($value, $fallback = '-') {
    if ($value === null || $value === '') return $fallback;
    if (is_scalar($value)) return (string) $value;
    $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $encoded === false ? $fallback : $encoded;
}

$health_groups = array(
    'environment' => array('title' => '运行环境', 'description' => 'PHP、数据库与图片处理扩展'),
    'directories' => array('title' => '目录与权限', 'description' => '仅检查项目相对路径，不会创建探测文件'),
    'runtime'     => array('title' => 'PHP 运行限制', 'description' => '上传与图像处理相关配置'),
    'database'    => array('title' => 'SQLite 状态', 'description' => '完整性、日志模式与查询索引；不会自动修复或重建'),
    'backup'      => array('title' => '备份概况', 'description' => '详细备份列表、手动创建与下载请前往"数据库备份"页'),
    'switches'    => array('title' => '功能开关', 'description' => '维护模式、公开 API 与运行时间的当前状态'),
);
$health_checks = array_fill_keys(array_keys($health_groups), array());
$health_summary = array('ok' => 0, 'warning' => 0, 'error' => 0);
$health_overall_status = 'ok';
$health_overall_text = '尚未开始检查';

if ($health_ran) {
// ========== PHP 与扩展 ==========
$php_status = version_compare(PHP_VERSION, '7.3.0', '>=') ? 'ok' : 'error';
mt_health_add_check(
    $health_checks,
    'environment',
    'PHP 版本',
    $php_status,
    PHP_VERSION,
    $php_status === 'ok'
        ? '当前版本满足 PHP 7.3+ 的运行要求。'
        : '当前版本低于 PHP 7.3，请由管理员升级 PHP；升级前请先备份站点与数据库。'
);

// 此处不再调用 db()：避免其 WAL 初始化与 mt_ensure_indexes() 产生写操作。
if ($pdo !== null) {
    try {
        $sqlite_version = $pdo->query('SELECT sqlite_version()')->fetchColumn();
        mt_health_add_check(
            $health_checks,
            'environment',
            'SQLite 版本',
            'ok',
            $sqlite_version ?: '已连接',
            '数据库连接正常。备份功能会按 SQLite 版本选择可用的只读快照方案。'
        );
    } catch (Throwable $e) {
        mt_health_add_check(
            $health_checks,
            'environment',
            'SQLite 版本',
            'error',
            '查询失败',
            '无法读取 SQLite 版本，请检查数据库连接与 PHP 错误日志。'
        );
    }
} else {
    mt_health_add_check(
        $health_checks,
        'environment',
        'SQLite 版本',
        'error',
        '连接失败',
        '数据库暂不可用，请检查 data/database.db 及 PHP 错误日志；不要删除数据库文件。'
    );
}

if (extension_loaded('gd') && function_exists('gd_info')) {
    $gd_info = @gd_info();
    $gd_version = is_array($gd_info) && !empty($gd_info['GD Version'])
        ? $gd_info['GD Version']
        : '已启用';
    mt_health_add_check(
        $health_checks,
        'environment',
        'GD 图像库',
        'ok',
        $gd_version,
        '可用于图片处理与水印。'
    );
} else {
    mt_health_add_check(
        $health_checks,
        'environment',
        'GD 图像库',
        'error',
        '不可用',
        '图片处理与水印功能不可用，请在 PHP 中启用 gd 扩展。'
    );
}

$freetype_ok = function_exists('imagettftext');
if ($freetype_ok) {
    mt_health_add_check(
        $health_checks,
        'environment',
        'GD FreeType',
        'ok',
        '已启用',
        '可使用 TrueType 字体绘制文字水印。'
    );
} else {
    mt_health_add_check(
        $health_checks,
        'environment',
        'GD FreeType',
        'warning',
        '不可用',
        '文字水印所需的 FreeType/imagettftext 不可用；如需 TTF 文字水印，请为 GD 启用 FreeType。'
    );
}

if (class_exists('ZipArchive')) {
    mt_health_add_check(
        $health_checks,
        'environment',
        'ZipArchive',
        'ok',
        '已启用',
        '可用于 ZIP/DOCX 等扩展功能。'
    );
} else {
    mt_health_add_check(
        $health_checks,
        'environment',
        'ZipArchive',
        'warning',
        '不可用',
        'ZIP/DOCX 解析等功能可能受限；需要时请启用 zip 扩展，普通图片上传不受影响。'
    );
}

if (class_exists('finfo') || function_exists('finfo_open')) {
    mt_health_add_check(
        $health_checks,
        'environment',
        'fileinfo',
        'ok',
        '已启用',
        '可识别上传文件的真实 MIME 类型。'
    );
} else {
    mt_health_add_check(
        $health_checks,
        'environment',
        'fileinfo',
        'error',
        '不可用',
        '图片真实类型校验无法完成，上传可能被拒绝；请启用 fileinfo 扩展。'
    );
}

$pdo_sqlite_ok = extension_loaded('pdo_sqlite')
    && class_exists('PDO')
    && in_array('sqlite', PDO::getAvailableDrivers(), true);
mt_health_add_check(
    $health_checks,
    'environment',
    'PDO SQLite',
    $pdo_sqlite_ok ? 'ok' : 'error',
    $pdo_sqlite_ok ? '已启用' : '不可用',
    $pdo_sqlite_ok
        ? 'PDO SQLite 驱动可用。'
        : '后台无法读写 SQLite，请启用 pdo_sqlite 扩展并检查数据库配置。'
);

if (function_exists('curl_init')) {
    $curl_info = function_exists('curl_version') ? @curl_version() : false;
    $curl_version = is_array($curl_info) && !empty($curl_info['version'])
        ? $curl_info['version']
        : '已启用';
    mt_health_add_check(
        $health_checks,
        'environment',
        'cURL',
        'ok',
        $curl_version,
        '可供后续外部接口或对象存储集成使用。'
    );
} else {
    mt_health_add_check(
        $health_checks,
        'environment',
        'cURL',
        'warning',
        '不可用',
        '当前本站核心上传与备份不依赖 cURL；后续接入外部服务前请启用 curl 扩展。'
    );
}

// ========== 目录（先采集原始状态，再读取日志，避免日志函数按需建目录影响结果） ==========
$project_root = dirname(__DIR__);
$directory_specs = array(
    array(
        'relative' => 'data/',
        'path' => $project_root . '/data',
        'missing_status' => 'error',
        'missing_advice' => '数据目录不存在，数据库、日志与备份可能无法工作；请恢复目录并检查运行账户权限。',
        'unwritable_status' => 'error',
        'unwritable_advice' => '目录不可写，可能导致数据库、日志或备份失败；请由服务器管理员调整目录权限。',
    ),
    array(
        'relative' => 'data/logs/',
        'path' => $project_root . '/data/logs',
        'missing_status' => 'warning',
        'missing_advice' => '日志目录尚不存在，写日志时会尝试自动创建；也可手动创建并给予运行账户写入权限。',
        'unwritable_status' => 'error',
        'unwritable_advice' => '目录不可写，操作与登录日志可能丢失；请检查运行账户的写入权限。',
    ),
    array(
        'relative' => 'data/backups/',
        'path' => $project_root . '/data/backups',
        'missing_status' => 'warning',
        'missing_advice' => '备份目录尚不存在，创建备份时会尝试自动建立；建议提前创建并限制 Web 直接访问。',
        'unwritable_status' => 'error',
        'unwritable_advice' => '目录不可写，新备份可能失败；请检查运行账户权限，并确认备份目录禁止公网直接访问。',
    ),
    array(
        'relative' => 'uploads/',
        'path' => $project_root . '/uploads',
        'missing_status' => 'error',
        'missing_advice' => '上传根目录不存在，图片上传可能失败；请恢复目录或由管理员创建并授权。',
        'unwritable_status' => 'error',
        'unwritable_advice' => '上传目录不可写，新图片可能无法保存；请检查目录所有者与写入权限。',
    ),
    array(
        'relative' => 'uploads/tmp/',
        'path' => $project_root . '/uploads/tmp',
        'optional' => true,
        'missing_status' => 'ok',
        'missing_advice' => '临时目录尚未创建，上传流程通常可按需生成；若上传失败，请检查 uploads/ 的写入权限。',
        'unwritable_status' => 'warning',
        'unwritable_advice' => '临时目录不可写，连续上传或草稿暂存可能失败；请检查权限，本页不会清理其中文件。',
    ),
    array(
        'relative' => 'admin/watermark/font/',
        'path' => $project_root . '/admin/watermark/font',
        'font' => true,
        'missing_status' => 'warning',
        'missing_advice' => '字体目录不存在，TTF 文字水印将不可用；如只使用图片水印，可暂时忽略。',
        'unwritable_status' => 'warning',
        'unwritable_advice' => '字体目录不可写不影响读取现有字体；仅在需要更换字体时由管理员调整权限。',
    ),
);

clearstatcache();
foreach ($directory_specs as $spec) {
    $path = $spec['path'];
    $exists = file_exists($path);
    $is_dir = is_dir($path);

    if (!$exists) {
        $status = $spec['missing_status'];
        $value = empty($spec['optional']) ? '不存在' : '未创建（可选）';
        $advice = $spec['missing_advice'];
    } elseif (!$is_dir) {
        $status = 'error';
        $value = '不是目录';
        $advice = '同名文件阻挡了目录路径，请由服务器管理员核对并恢复，不要直接删除不明文件。';
    } else {
        $writable = @is_writable($path);
        $readable = @is_readable($path);

        if (!empty($spec['font'])) {
            if (!$readable) {
                $status = 'error';
                $value = '存在但不可读';
                $advice = '现有字体无法读取，文字水印可能失败；请检查读取权限。';
            } else {
                $status = 'ok';
                $value = $writable ? '存在 · 可读 · 可写' : '存在 · 可读 · 不可写';
                $advice = $writable
                    ? '字体可正常读取；如非维护需要，建议仅允许管理员在维护时写入。'
                    : '运行只需读取字体，不可写通常更安全，无需仅为运行开放写入权限。';
            }
        } elseif (!$writable) {
            $status = $spec['unwritable_status'];
            $value = $readable ? '存在 · 可读 · 不可写' : '存在 · 不可写';
            $advice = $spec['unwritable_advice'];
        } elseif (!$readable) {
            $status = 'warning';
            $value = '存在 · 可写 · 不可读';
            $advice = '目录可写但无法读取，可能影响文件列表或备份下载；请核对权限配置。';
        } else {
            $status = 'ok';
            $value = '存在 · 可读 · 可写';
            $advice = empty($spec['optional'])
                ? '目录状态正常；请继续保持禁止目录列表与未授权直接访问。'
                : '可选临时目录已存在且可写；本页不会自动清理临时文件。';
        }
    }

    mt_health_add_check(
        $health_checks,
        'directories',
        $spec['relative'],
        $status,
        $value,
        $advice
    );
}

// ========== PHP 运行限制 ==========
$upload_max_raw = ini_get('upload_max_filesize');
$post_max_raw = ini_get('post_max_size');
$memory_raw = ini_get('memory_limit');
$exec_raw = ini_get('max_execution_time');
$upload_max_bytes = mt_health_ini_bytes($upload_max_raw);
$post_max_bytes = mt_health_ini_bytes($post_max_raw);
$memory_bytes = mt_health_ini_bytes($memory_raw);
$exec_seconds = is_numeric($exec_raw) ? (int) $exec_raw : null;
$image_max_bytes = defined('MEITU_UPLOAD_IMAGE_MAX_BYTES')
    ? MEITU_UPLOAD_IMAGE_MAX_BYTES
    : 10 * 1024 * 1024;

if ($upload_max_bytes === null) {
    $upload_status = 'warning';
    $upload_advice = '无法解析当前配置，请由管理员核对 php.ini。';
} elseif ($upload_max_bytes !== -1 && $upload_max_bytes < $image_max_bytes) {
    $upload_status = 'warning';
    $upload_advice = '当前值低于单张图片 ' . floor($image_max_bytes / 1048576) . 'MB 的业务上限，较大图片会上传失败；如需大图，请调大并同步调整 post_max_size。';
} else {
    $upload_status = 'ok';
    $upload_advice = '当前值不低于单张图片业务上限；多图上传还需结合请求总量与 post_max_size 判断。';
}
mt_health_add_check($health_checks, 'runtime', 'upload_max_filesize', $upload_status, $upload_max_raw === false ? '未设置' : $upload_max_raw, $upload_advice);

if ($post_max_bytes === null || $upload_max_bytes === null) {
    $post_status = 'warning';
    $post_advice = '无法完整比较上传与 POST 限制，请由管理员核对 php.ini。';
} elseif ($post_max_bytes !== -1 && $post_max_bytes < $upload_max_bytes) {
    $post_status = 'warning';
    $post_advice = 'post_max_size 小于 upload_max_filesize，较大表单或多图请求可能被整体丢弃；建议略大于单次请求的上传总量。';
} elseif ($post_max_bytes !== -1 && $post_max_bytes < $image_max_bytes) {
    $post_status = 'warning';
    $post_advice = '当前值低于单张图片业务上限，建议至少覆盖单张图片及表单开销；多图上传应按单次总大小继续调大。';
} else {
    $post_status = 'ok';
    $post_advice = '当前值可覆盖单张图片上限；如一次上传多张原图，仍应按请求总大小预留空间。';
}
mt_health_add_check($health_checks, 'runtime', 'post_max_size', $post_status, $post_max_raw === false ? '未设置' : $post_max_raw, $post_advice);

if ($memory_bytes === -1) {
    $memory_status = 'warning';
    $memory_advice = '内存不设上限时，异常图像处理可能占用过多资源；建议结合服务器内存设置合理上限。';
} elseif ($memory_bytes === null) {
    $memory_status = 'warning';
    $memory_advice = '无法解析内存限制，请由管理员核对 php.ini。';
} elseif ($memory_bytes < 128 * 1024 * 1024) {
    $memory_status = 'warning';
    $memory_advice = '建议至少 128MB，大图缩略图或水印处理可能因内存不足失败；调整后需重启 PHP 生效。';
} else {
    $memory_status = 'ok';
    $memory_advice = '当前配置可满足常规图片处理；超大图仍可能需要更高内存。';
}
mt_health_add_check($health_checks, 'runtime', 'memory_limit', $memory_status, $memory_raw === false ? '未设置' : $memory_raw, $memory_advice);

if ($exec_seconds === null) {
    $exec_status = 'warning';
    $exec_advice = '无法解析最大执行时间，请由管理员核对 php.ini。';
} elseif ($exec_seconds === 0) {
    $exec_status = 'warning';
    $exec_advice = '执行时间不设上限，异常任务可能长期占用 PHP 进程；生产环境建议设置合理上限。';
} elseif ($exec_seconds < 30) {
    $exec_status = 'warning';
    $exec_advice = '不足 30 秒，备份、缩略图或水印处理可能超时；建议至少 30 秒，并按实际任务调整。';
} else {
    $exec_status = 'ok';
    $exec_advice = '常规页面与图像处理通常足够；大数据库备份仍可能需要更长时间。';
}
mt_health_add_check($health_checks, 'runtime', 'max_execution_time', $exec_status, $exec_raw === false ? '未设置' : $exec_raw . ' 秒', $exec_advice);

// ========== 数据库只读检查 ==========
if ($pdo === null) {
    mt_health_add_check($health_checks, 'database', 'PRAGMA integrity_check', 'error', '未执行', '数据库连接不可用；恢复连接后再检查完整性。');
    mt_health_add_check($health_checks, 'database', 'PRAGMA journal_mode', 'error', '未执行', '数据库连接不可用，无法读取日志模式。');
    foreach (array('idx_images_post_sort', 'idx_posts_status_date', 'idx_ads_position_status_sort') as $index_name) {
        mt_health_add_check($health_checks, 'database', $index_name, 'error', '未检查', '数据库连接不可用；本页不会自动创建索引。');
    }
} else {
    try {
        $integrity_rows = $pdo->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN);
        $integrity_rows = is_array($integrity_rows) ? $integrity_rows : array();
        $integrity_ok = count($integrity_rows) === 1 && (string) $integrity_rows[0] === 'ok';
        if ($integrity_ok) {
            mt_health_add_check(
                $health_checks,
                'database',
                'PRAGMA integrity_check',
                'ok',
                'ok',
                'SQLite 未报告页或索引完整性错误；该结果不等同于备份可恢复性验证。'
            );
        } else {
            $first_error = count($integrity_rows) ? mt_health_log_text($integrity_rows[0], '未知错误') : '未返回结果';
            $error_count = count($integrity_rows);
            mt_health_add_check(
                $health_checks,
                'database',
                'PRAGMA integrity_check',
                'error',
                '发现 ' . $error_count . ' 项异常',
                '首项：' . $first_error . '。请停止不必要写入并先保留现有数据库与备份，再由专业人员评估；本页不会修复或删除数据。'
            );
        }
    } catch (Throwable $e) {
        mt_health_add_check(
            $health_checks,
            'database',
            'PRAGMA integrity_check',
            'error',
            '检查失败',
            '完整性检查无法完成，请查看 PHP 错误日志与数据库锁状态；不要删除 -wal 或 -journal 文件。'
        );
    }

    try {
        $journal_mode = strtolower((string) $pdo->query('PRAGMA journal_mode')->fetchColumn());
        if ($journal_mode === 'wal') {
            $journal_status = 'ok';
            $journal_advice = 'WAL 模式有利于并发读写；请勿在有活跃写入时删除 -wal 或 -shm 文件。';
        } elseif ($journal_mode === '') {
            $journal_status = 'warning';
            $journal_advice = '未读取到日志模式，请核对数据库连接与权限。';
        } else {
            $journal_status = 'warning';
            $journal_advice = '当前不是 WAL；如遇到并发读写锁等待，可由管理员在维护窗口评估调整，本页不会修改该设置。';
        }
        mt_health_add_check($health_checks, 'database', 'PRAGMA journal_mode', $journal_status, $journal_mode ?: '未知', $journal_advice);
    } catch (Throwable $e) {
        mt_health_add_check($health_checks, 'database', 'PRAGMA journal_mode', 'error', '查询失败', '无法读取日志模式，请检查数据库连接与 PHP 错误日志。');
    }

    $expected_indexes = array(
        'idx_images_post_sort',
        'idx_posts_status_date',
        'idx_ads_position_status_sort',
    );
    $existing_indexes = array();
    $index_query_ok = true;
    try {
        $index_rows = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'index'")->fetchAll(PDO::FETCH_COLUMN);
        $existing_indexes = array_flip(array_map('strval', is_array($index_rows) ? $index_rows : array()));
    } catch (Throwable $e) {
        $index_query_ok = false;
    }

    foreach ($expected_indexes as $index_name) {
        if (!$index_query_ok) {
            mt_health_add_check($health_checks, 'database', $index_name, 'error', '查询失败', '无法读取索引清单；本页不会自动创建或修复索引。');
        } elseif (isset($existing_indexes[$index_name])) {
            mt_health_add_check($health_checks, 'database', $index_name, 'ok', '存在', '预期查询索引已存在。');
        } else {
            mt_health_add_check($health_checks, 'database', $index_name, 'warning', '缺失', '可能影响列表查询速度；请在数据库维护流程中核对，本页不会自动创建索引。');
        }
    }
}

// ========== 最近备份统计 ==========
$backups_50 = mt_list_db_backups(50);
$backup_count = count($backups_50);
$latest_backup = !empty($backups_50[0]) ? $backups_50[0] : null;

if ($backup_count === 0) {
    mt_health_add_check($health_checks, 'backup', '备份数量', 'warning', '0 份', '尚未发现符合命名规则且可读取的备份；请前往数据库页创建一次完整备份。');
} else {
    mt_health_add_check(
        $health_checks,
        'backup',
        '备份数量',
        'ok',
        (string) $backup_count . ' 份（最多统计 50 份）',
        '仅统计可读取的 database-*.db 文件；手动备份不会被本页清理。'
    );
}

if ($latest_backup === null) {
    mt_health_add_check($health_checks, 'backup', '最近成功备份', 'warning', '暂无记录', '没有可展示的成功生成文件；本页不会自动备份，也不会删除旧备份。');
} else {
    $latest_time = (int) $latest_backup['mtime'];
    $backup_age = time() - $latest_time;
    if ($backup_age > 7 * 86400) {
        $latest_status = 'warning';
        $latest_advice = '最近备份已超过 7 天，建议尽快确认每日备份任务并保留一份可恢复的离线副本。';
    } elseif ($backup_age < -300) {
        $latest_status = 'warning';
        $latest_advice = '备份文件时间晚于服务器当前时间，请核对系统时区与文件时间。';
    } else {
        $latest_status = 'ok';
        $latest_advice = '这是最近一份已完成的备份文件；文件存在不代表已验证可恢复，建议定期做恢复演练。';
    }
    mt_health_add_check(
        $health_checks,
        'backup',
        '最近成功备份',
        $latest_status,
        date('Y-m-d H:i:s', $latest_time),
        $latest_advice
    );
}

// ========== 功能开关（只读） ==========
$maintenance_on = my_option('maintenance_mode', '0') === '1';
$api_external = my_option('api_external_enabled', '1') !== '0';
$exec_time_on = my_option('exec_time_enabled', '0') === '1';

mt_health_add_check(
    $health_checks,
    'switches',
    '维护模式',
    $maintenance_on ? 'warning' : 'ok',
    $maintenance_on ? '已开启' : '已关闭',
    $maintenance_on
        ? '前台与公开 API 会返回维护提示；如非计划维护，请在功能扩展中关闭。'
        : '前台与公开 API 按正常状态访问，后台不受维护模式影响。'
);
mt_health_add_check(
    $health_checks,
    'switches',
    '公开 API 访问',
    $api_external ? 'warning' : 'ok',
    $api_external ? '允许外部调用' : '仅限本站页面调用',
    $api_external
        ? '如无跨站或第三方集成需求，建议在功能扩展中关闭外部调用，减少暴露面。'
        : '跨站请求与直接访问受到限制；如需外部集成，请在功能扩展中评估后开启。'
);
mt_health_add_check(
    $health_checks,
    'switches',
    '页面运行时间',
    $exec_time_on ? 'warning' : 'ok',
    $exec_time_on ? '显示' : '隐藏',
    $exec_time_on
        ? '前台、后台及 API 会输出耗时信息；生产环境如非排查需要，建议关闭。'
        : '页面不主动展示生成耗时；需要排查性能时可在功能扩展中临时开启。'
);

// ========== 汇总统计（仅在执行巡检后计算） ==========
if ($health_ran) {

$health_summary = array('ok' => 0, 'warning' => 0, 'error' => 0);
foreach ($health_checks as $group_checks) {
    foreach ($group_checks as $check) {
        if (isset($health_summary[$check['status']])) {
            $health_summary[$check['status']]++;
        }
    }
}
if ($health_summary['error'] > 0) {
    $health_overall_status = 'error';
    $health_overall_text = '存在不可用项，请优先处理';
} elseif ($health_summary['warning'] > 0) {
    $health_overall_status = 'warning';
    $health_overall_text = '站点可运行，但有需要关注的项目';
} else {
    $health_overall_status = 'ok';
    $health_overall_text = '未发现明显异常';
}
$health_status_labels = array('ok' => '正常', 'warning' => '警告', 'error' => '不可用');

} // end summary if
} // end 巡检 if

// ========== 视图渲染 ==========
admin_header(array(
    'title' => '站点健康',
    'slug' => 'extend',
    'css' => array('health'),
    'body_class' => 'health-page',
));

// 视图变量：$health_groups $health_checks $health_summary $health_overall_*
// $health_status_labels
include __DIR__ . '/views/health.php';

admin_footer();
