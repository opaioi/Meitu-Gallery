<?php
/**
 * 后台 GET 页面渲染烟雾测试（CLI only）。
 *
 * 用法：
 *   php tests/smoke.php
 *   php tests/smoke.php --php=C:\phpstudy_pro\Extensions\php\php7.3.4nts\php.exe
 *   set SMOKE_PHP=C:\path\to\php.exe && php tests/smoke.php
 *
 * 退出码：0 全部通过；1 渲染失败；2 数据库未安装或缺少必要表。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('404 Not Found');
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('SMOKE_TEST', true);

define('SMOKE_ROOT', dirname(__DIR__));
define('SMOKE_RESULT_MARKER', '__MEITU_SMOKE_RESULT__');

function smoke_rel_path($path) {
    $path = str_replace('\\', '/', (string) $path);
    $root = str_replace('\\', '/', SMOKE_ROOT);
    if (strpos($path, $root . '/') === 0) {
        $path = substr($path, strlen($root) + 1);
    }
    return $path;
}

function smoke_error_name($type) {
    $names = array(
        E_ERROR => 'E_ERROR',
        E_WARNING => 'E_WARNING',
        E_PARSE => 'E_PARSE',
        E_NOTICE => 'E_NOTICE',
        E_CORE_ERROR => 'E_CORE_ERROR',
        E_CORE_WARNING => 'E_CORE_WARNING',
        E_COMPILE_ERROR => 'E_COMPILE_ERROR',
        E_COMPILE_WARNING => 'E_COMPILE_WARNING',
        E_USER_ERROR => 'E_USER_ERROR',
        E_USER_WARNING => 'E_USER_WARNING',
        E_USER_NOTICE => 'E_USER_NOTICE',
        E_STRICT => 'E_STRICT',
        E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
        E_DEPRECATED => 'E_DEPRECATED',
        E_USER_DEPRECATED => 'E_USER_DEPRECATED',
    );
    return isset($names[$type]) ? $names[$type] : 'E_UNKNOWN(' . $type . ')';
}

function smoke_add_error($message) {
    if (!isset($GLOBALS['smoke_errors'])) {
        $GLOBALS['smoke_errors'] = array();
    }
    $GLOBALS['smoke_errors'][] = (string) $message;
}

function smoke_add_exception(Throwable $e) {
    // ErrorException 已由错误处理器记录，避免重复。
    if ($e instanceof ErrorException) {
        return;
    }
    smoke_add_error(sprintf(
        '%s: %s in %s:%d',
        get_class($e),
        $e->getMessage(),
        smoke_rel_path($e->getFile()),
        $e->getLine()
    ));
}

function smoke_capture_html() {
    $level = isset($GLOBALS['smoke_buffer_level']) ? $GLOBALS['smoke_buffer_level'] : 0;
    $chunks = array();
    while (ob_get_level() > $level) {
        $chunk = ob_get_clean();
        if ($chunk !== false) {
            // 先产生的内容位于外层缓冲区，因此最终按外到内的顺序拼接。
            array_unshift($chunks, $chunk);
        }
    }
    return implode('', $chunks);
}

function smoke_close_session() {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    try {
        session_write_close();
    } catch (Throwable $e) {
        smoke_add_exception($e);
    }
}

function smoke_send_result($completed) {
    if (!empty($GLOBALS['smoke_result_sent'])) {
        return;
    }
    $GLOBALS['smoke_result_sent'] = true;

    $html = smoke_capture_html();
    $headers = function_exists('headers_list') ? headers_list() : array();
    $location = '';
    foreach ($headers as $header) {
        if (stripos($header, 'Location:') === 0) {
            $location = trim(substr($header, strlen('Location:')));
            break;
        }
    }

    $result = array(
        'completed' => (bool) $completed,
        'bytes' => strlen($html),
        'html' => base64_encode($html),
        'errors' => isset($GLOBALS['smoke_errors']) ? array_values($GLOBALS['smoke_errors']) : array(),
        'status' => function_exists('http_response_code') ? http_response_code() : null,
        'location' => $location,
        'session_id' => session_id(),
    );

    $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    fwrite(STDOUT, "\n" . SMOKE_RESULT_MARKER . $json . "\n");
}

function smoke_worker_shutdown() {
    if (!empty($GLOBALS['smoke_result_sent'])) {
        return;
    }

    $fatal = error_get_last();
    if ($fatal && in_array($fatal['type'], array(
        E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR,
    ), true)) {
        smoke_add_error(sprintf(
            'FATAL %s: %s in %s:%d',
            smoke_error_name($fatal['type']),
            $fatal['message'],
            smoke_rel_path($fatal['file']),
            $fatal['line']
        ));
    }

    smoke_close_session();
    smoke_send_result(!empty($GLOBALS['smoke_completed']));
}

function smoke_run_worker($encodedJob) {
    // 模拟正常入口的全局作用域：func/db.php 的 db() 会读取这些全局变量。
    global $pdo, $db_config, $site_config;

    $job = json_decode(base64_decode($encodedJob, true), true);
    if (!is_array($job) || empty($job['page'])) {
        fwrite(STDERR, "Invalid smoke worker job.\n");
        exit(1);
    }

    $pageFile = basename($job['page']);
    $controller = SMOKE_ROOT . '/admin/' . $pageFile;
    $uri = '/admin/' . $pageFile;

    $GLOBALS['smoke_errors'] = array();
    $GLOBALS['smoke_completed'] = false;
    $GLOBALS['smoke_result_sent'] = false;

    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('log_errors', '0');

    set_error_handler(function ($errno, $errstr, $errfile, $errline) {
        // 尊重 @ 抑制；普通 E_ALL 错误全部记录并转为异常。
        if (!(error_reporting() & $errno)) {
            return false;
        }
        smoke_add_error(sprintf(
            '%s: %s in %s:%d',
            smoke_error_name($errno),
            $errstr,
            smoke_rel_path($errfile),
            $errline
        ));
        throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
    }, E_ALL);

    register_shutdown_function('smoke_worker_shutdown');

    $_GET = array();
    $_POST = array();
    $_FILES = array();
    $_COOKIE = array();
    $_REQUEST = array();

    $_SERVER['SCRIPT_NAME'] = $uri;
    $_SERVER['PHP_SELF'] = $uri;
    $_SERVER['REQUEST_URI'] = $uri;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_SERVER['SERVER_NAME'] = '127.0.0.1';
    $_SERVER['SERVER_PORT'] = '80';
    $_SERVER['QUERY_STRING'] = '';
    $_SERVER['SCRIPT_FILENAME'] = $controller;
    $_SERVER['DOCUMENT_ROOT'] = SMOKE_ROOT;
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_ACCEPT'] = 'text/html,application/xhtml+xml';
    unset($_SERVER['HTTPS'], $_SERVER['HTTP_COOKIE'], $_SERVER['HTTP_X_REQUESTED_WITH']);

    $previousBufferLevel = ob_get_level();
    $GLOBALS['smoke_buffer_level'] = $previousBufferLevel;
    ob_start();
    http_response_code(200);

    try {
        if (!is_file($controller)) {
            throw new RuntimeException('Controller not found: admin/' . $pageFile);
        }
        if (!is_dir($job['session_path'])) {
            throw new RuntimeException('Session directory missing: ' . $job['session_path']);
        }

        ini_set('session.save_handler', 'files');
        ini_set('session.save_path', $job['session_path']);
        ini_set('session.use_cookies', '0');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_strict_mode', '0');
        ini_set('session.gc_probability', '0');
        session_save_path($job['session_path']);
        session_id($job['session_id']);
        session_start();

        // 先加载引导，再替换全局 PDO：既保持业务配置一致，又从连接层禁止写库。
        require_once SMOKE_ROOT . '/func/db.php';
        $pdo = new PDO('sqlite:' . $db_config['file'], null, null, array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ));
        $pdo->exec('PRAGMA query_only = ON');
        $pdo->exec('PRAGMA foreign_keys = ON');

        if (!empty($job['admin_id'])) {
            $_SESSION['admin_user_id'] = (int) $job['admin_id'];
            $_SESSION['admin_username'] = 'smoke_test';
            $pwd_hash = $pdo->prepare('SELECT password FROM meitu_users WHERE id = ?');
            $pwd_hash->execute(array((int) $job['admin_id']));
            $pwd_hash = $pwd_hash->fetchColumn();
            $_SESSION['admin_pwd_tag'] = substr(hash('sha256', (string)$pwd_hash), 0, 24);
        } else {
            $_SESSION = array();
        }

        chdir(SMOKE_ROOT . '/admin');
        include $controller;

        $GLOBALS['smoke_completed'] = true;
        smoke_close_session();
        smoke_send_result(true);
        exit(0);
    } catch (Throwable $e) {
        smoke_add_exception($e);
        smoke_close_session();
        smoke_send_result(false);
        exit(1);
    }
}

function smoke_database_skip($message) {
    fwrite(STDOUT, 'SKIP: ' . $message . "\n");
    exit(2);
}

function smoke_resolve_php($argv) {
    $explicit = null;
    $args = array_slice($argv, 1);
    $count = count($args);

    for ($i = 0; $i < $count; $i++) {
        $arg = $args[$i];
        if ($arg === '--php' || $arg === '--php-bin') {
            if (!isset($args[$i + 1])) {
                fwrite(STDERR, "FAIL: {$arg} requires a PHP executable path.\n");
                exit(1);
            }
            $explicit = $args[++$i];
        } elseif (strpos($arg, '--php=') === 0 || strpos($arg, '--php-bin=') === 0) {
            $parts = explode('=', $arg, 2);
            $explicit = $parts[1];
        } elseif ($arg === '--help' || $arg === '-h') {
            fwrite(STDOUT, "Usage: php tests/smoke.php [--php=/path/to/php.exe]\n");
            exit(0);
        } elseif ($arg !== '' && $arg[0] !== '-' && $explicit === null) {
            $explicit = $arg;
        }
    }

    if ($explicit === null || $explicit === '') {
        foreach (array('SMOKE_PHP', 'SMOKE_PHP_BINARY', 'TEST_PHP_EXECUTABLE') as $envName) {
            $envValue = getenv($envName);
            if ($envValue !== false && trim($envValue) !== '') {
                $explicit = trim($envValue, "\"'");
                break;
            }
        }
    }

    if ($explicit !== null && $explicit !== '') {
        if (!is_file($explicit)) {
            fwrite(STDERR, 'FAIL: specified PHP executable not found: ' . $explicit . "\n");
            exit(1);
        }
        return $explicit;
    }

    $default = 'C:\\phpstudy_pro\\Extensions\\php\\php7.3.4nts\\php.exe';
    if (is_file($default)) {
        return $default;
    }
    if (PHP_BINARY === '' || !is_file(PHP_BINARY)) {
        fwrite(STDERR, "FAIL: cannot locate a PHP executable.\n");
        exit(1);
    }
    return PHP_BINARY;
}

function smoke_preflight_database() {
    $configFile = SMOKE_ROOT . '/config.php';
    if (!is_file($configFile)) {
        smoke_database_skip('config.php not found; database is not installed.');
    }

    $db_config = null;
    require $configFile;
    if (!is_array($db_config) || empty($db_config['file'])) {
        smoke_database_skip('database config is unavailable.');
    }

    $dbFile = $db_config['file'];
    if (!is_file($dbFile)) {
        smoke_database_skip('SQLite database file is missing: ' . smoke_rel_path($dbFile));
    }

    if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        fwrite(STDERR, "FAIL: pdo_sqlite extension is required.\n");
        exit(1);
    }

    try {
        $options = array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 3,
        );
        if (defined('PDO::SQLITE_ATTR_OPEN_FLAGS') && defined('PDO::SQLITE_OPEN_READONLY')) {
            $options[PDO::SQLITE_ATTR_OPEN_FLAGS] = PDO::SQLITE_OPEN_READONLY;
        }
        $pdo = new PDO('sqlite:' . $dbFile, null, null, $options);
        $existing = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        $required = array('meitu_users', 'meitu_options', 'meitu_posts', 'meitu_images', 'meitu_ads');
        $missing = array_values(array_diff($required, $existing));
        if ($missing) {
            smoke_database_skip('missing table(s): ' . implode(', ', $missing));
        }

        $adminId = $pdo->query('SELECT id FROM meitu_users ORDER BY id LIMIT 1')->fetchColumn();
        if (!$adminId) {
            smoke_database_skip('meitu_users has no administrator account.');
        }
        $pdo = null;
        return array($dbFile, (int) $adminId);
    } catch (PDOException $e) {
        fwrite(STDERR, 'FAIL: cannot read database schema: ' . $e->getMessage() . "\n");
        exit(1);
    }
}

function smoke_run_process($phpBinary, $job, &$stdout, &$stderr, &$timedOut) {
    $encodedJob = base64_encode(json_encode($job));
    $command = escapeshellarg($phpBinary)
        . ' -d error_reporting=E_ALL -d display_errors=1 -d log_errors=0'
        . ' ' . escapeshellarg(__FILE__)
        . ' --_smoke_job=' . escapeshellarg($encodedJob);

    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );

    // Windows 下 escapeshellarg() 生成双引号；部分 cmd 环境会误解析整条命令。
    // 直接交给 CreateProcess，参数仍逐项转义，避免经过 cmd.exe。
    $options = DIRECTORY_SEPARATOR === '\\' ? array('bypass_shell' => true) : array();
    $process = proc_open($command, $descriptors, $pipes, SMOKE_ROOT . '/admin', null, $options);
    if (!is_resource($process)) {
        return -1;
    }

    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $stdout = '';
    $stderr = '';
    $timedOut = false;
    $started = microtime(true);
    $exitCode = -1;

    while (true) {
        $status = proc_get_status($process);
        $outChunk = stream_get_contents($pipes[1]);
        $errChunk = stream_get_contents($pipes[2]);
        if (is_string($outChunk)) {
            $stdout .= $outChunk;
        }
        if (is_string($errChunk)) {
            $stderr .= $errChunk;
        }

        if (!$status['running']) {
            $exitCode = $status['exitcode'];
            break;
        }

        if (microtime(true) - $started > 60) {
            $timedOut = true;
            proc_terminate($process, 9);
            usleep(200000);
        }

        usleep(20000);
    }

    $outChunk = stream_get_contents($pipes[1]);
    $errChunk = stream_get_contents($pipes[2]);
    if (is_string($outChunk)) {
        $stdout .= $outChunk;
    }
    if (is_string($errChunk)) {
        $stderr .= $errChunk;
    }
    fclose($pipes[1]);
    fclose($pipes[2]);

    $closeCode = proc_close($process);
    if ($exitCode === -1 && $closeCode !== -1) {
        $exitCode = $closeCode;
    }
    return $exitCode;
}

function smoke_parse_result($stdout) {
    $markerPosition = strrpos($stdout, SMOKE_RESULT_MARKER);
    if ($markerPosition === false) {
        return null;
    }
    $json = trim(substr($stdout, $markerPosition + strlen(SMOKE_RESULT_MARKER)));
    $result = json_decode($json, true);
    return is_array($result) ? $result : null;
}

function smoke_safe_session_id($sessionId) {
    return is_string($sessionId) && preg_match('/^[A-Za-z0-9,-]{1,128}$/', $sessionId);
}

// Worker dispatch：父进程只负责调度，页面全部在独立子进程中 include。
foreach (array_slice($argv, 1) as $smokeArg) {
    if (strpos($smokeArg, '--_smoke_job=') === 0) {
        smoke_run_worker(substr($smokeArg, strlen('--_smoke_job=')));
        exit(0);
    }
}

$phpBinary = smoke_resolve_php($argv);
list($dbFile, $adminId) = smoke_preflight_database();

$runId = date('YmdHis') . bin2hex(random_bytes(4));
$sessionPrefix = 'smoke' . $runId;
$sessionBase = SMOKE_ROOT . '/data/_smoke_sess';
$sessionBaseExisted = is_dir($sessionBase);
if (!$sessionBaseExisted && !is_dir($sessionBase)) {
    if (!@mkdir($sessionBase, 0755, true) && !is_dir($sessionBase)) {
        fwrite(STDERR, 'FAIL: cannot create isolated session directory: ' . $sessionBase . "\n");
        exit(1);
    }
}
if (!is_writable($sessionBase)) {
    if (!$sessionBaseExisted) {
        @rmdir($sessionBase);
    }
    fwrite(STDERR, 'FAIL: isolated session directory is not writable: ' . $sessionBase . "\n");
    exit(1);
}

$pages = array(
    array('label' => 'dashboard', 'file' => 'dashboard.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'posts', 'file' => 'posts.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'post-edit', 'file' => 'post-edit.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'media', 'file' => 'media.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'ad', 'file' => 'ad.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'users', 'file' => 'users.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'settings', 'file' => 'settings.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'extend', 'file' => 'extend.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'health', 'file' => 'health.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'backups', 'file' => 'backups.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'logs', 'file' => 'logs.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'optimize', 'file' => 'optimize.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'db', 'file' => 'db.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'watermark', 'file' => 'watermark.php', 'marker' => 'admin-content', 'admin' => true),
    array('label' => 'login', 'file' => 'login.php', 'marker' => 'admin-login-body', 'admin' => false),
);

$trackedSessionFiles = array();
$failed = 0;
$passed = 0;
$totalBytes = 0;
$exitCode = 1;

fwrite(STDOUT, 'PHP: ' . $phpBinary . "\n");
fwrite(STDOUT, 'DB:  ' . smoke_rel_path($dbFile) . " (admin id {$adminId})\n");
fwrite(STDOUT, "Session path: data/_smoke_sess (GC disabled)\n\n");

try {
    foreach ($pages as $index => $page) {
        $sessionId = $sessionPrefix . sprintf('%02d', $index);
        $trackedSessionFiles[] = $sessionBase . '/sess_' . $sessionId;

        $job = array(
            'page' => $page['file'],
            'admin_id' => $page['admin'] ? $adminId : 0,
            'session_path' => $sessionBase,
            'session_id' => $sessionId,
        );

        $stdout = '';
        $stderr = '';
        $timedOut = false;
        $processExit = smoke_run_process($phpBinary, $job, $stdout, $stderr, $timedOut);
        $result = smoke_parse_result($stdout);

        $errors = array();
        $reasons = array();
        $html = '';
        $bytes = 0;

        if ($result !== null) {
            $html = base64_decode((string) $result['html'], true);
            if ($html === false) {
                $html = '';
                $errors[] = 'Unable to decode rendered HTML.';
            }
            $bytes = isset($result['bytes']) ? (int) $result['bytes'] : strlen($html);
            if (!empty($result['errors']) && is_array($result['errors'])) {
                $errors = array_merge($errors, $result['errors']);
            }
            if (empty($result['completed'])) {
                $reasons[] = 'controller exited before normal completion';
            }
            if (!empty($result['location'])) {
                $reasons[] = 'unexpected redirect to ' . $result['location'];
            }
            if (isset($result['status']) && (int) $result['status'] !== 200) {
                $reasons[] = 'HTTP status ' . $result['status'];
            }
        } else {
            $bytes = strlen($stdout);
            $errors[] = 'No structured worker result (fatal startup error or killed process).';
        }

        if ($timedOut) {
            $reasons[] = 'timeout after 60 seconds';
        }
        if ($processExit !== 0) {
            $reasons[] = 'worker exit code ' . $processExit;
        }
        if (trim($stderr) !== '') {
            $errors[] = 'STDERR: ' . trim($stderr);
        }
        if ($html === '' || strpos($html, $page['marker']) === false) {
            $reasons[] = 'missing marker ' . $page['marker'];
        }

        $ok = !$errors && !$reasons;
        if ($ok) {
            $passed++;
            fwrite(STDOUT, sprintf("[PASS] %-10s %9d bytes\n", $page['label'], $bytes));
        } else {
            $failed++;
            fwrite(STDOUT, sprintf("[FAIL] %-10s %9d bytes\n", $page['label'], $bytes));
            foreach ($errors as $error) {
                $summary = preg_replace('/\s+/', ' ', trim($error));
                if (strlen($summary) > 600) {
                    $summary = substr($summary, 0, 597) . '...';
                }
                fwrite(STDOUT, '       ERROR: ' . $summary . "\n");
            }
            if ($reasons) {
                fwrite(STDOUT, '       REASON: ' . implode('; ', $reasons) . "\n");
            }
        }
        $totalBytes += $bytes;
    }

    fwrite(STDOUT, "\n{$passed} passed, {$failed} failed, " . count($pages) . " pages, {$totalBytes} rendered bytes\n");
    $exitCode = $failed === 0 ? 0 : 1;
} catch (Throwable $e) {
    $failed++;
    fwrite(STDERR, 'FAIL: smoke harness: ' . $e->getMessage() . "\n");
    $exitCode = 1;
} finally {
    $removed = 0;
    foreach (array_unique($trackedSessionFiles) as $sessionFile) {
        if (is_file($sessionFile) && @unlink($sessionFile)) {
            $removed++;
        }
    }

    $removedDirectory = false;
    if (!$sessionBaseExisted && is_dir($sessionBase)) {
        $entries = @scandir($sessionBase);
        if (is_array($entries) && count($entries) <= 2) {
            $removedDirectory = @rmdir($sessionBase);
        }
    }

    fwrite(STDOUT, sprintf(
        "CLEANUP: removed %d own session file(s)%s.\n",
        $removed,
        $removedDirectory ? ' and temporary session directory' : ''
    ));
}

exit($exitCode);
