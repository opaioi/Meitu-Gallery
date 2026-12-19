<?php
/**
 * SQLite 完整数据库备份
 *
 * 优先使用 SQLite 3.27+ 的 VACUUM INTO；
 * 旧版本依次使用 SQLite3::backup、PDO 只读快照流式复制，不直接复制 WAL 主库文件。
 */

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/db.php';

/**
 * 备份目录（默认 data/backups）
 *
 * @param bool $create 是否创建目录及防列目录索引页
 * @return string
 */
function mt_backup_dir($create = false) {
    global $db_config;

    $db_file = $db_config['file'] ?? dirname(__DIR__) . '/data/database.db';
    $data_dir = realpath(dirname($db_file));
    if ($data_dir === false) {
        $data_dir = dirname($db_file);
    }

    $dir = rtrim($data_dir, '/\\') . DIRECTORY_SEPARATOR . 'backups';

    if ($create && !is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('无法创建备份目录');
    }

    if ($create && is_dir($dir)) {
        $index_file = $dir . DIRECTORY_SEPARATOR . 'index.html';
        if (!is_file($index_file)) {
            $html = '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><title>备份目录</title></head><body></body></html>';
            if (@file_put_contents($index_file, $html) === false && !is_file($index_file)) {
                throw new RuntimeException('无法创建备份目录索引页');
            }
        }
    }

    return $dir;
}

/**
 * 生成尚未占用的正式备份路径
 */
function mt_backup_final_path($dir, $tag) {
    $base = 'database-' . date('Ymd-His') . '-' . $tag;
    $filename = $base . '.db';
    $suffix = 2;

    while (file_exists($dir . DIRECTORY_SEPARATOR . $filename)) {
        $filename = $base . '-' . $suffix . '.db';
        $suffix++;
    }

    return $dir . DIRECTORY_SEPARATOR . $filename;
}

/**
 * 生成同目录临时文件路径（VACUUM INTO 要求目标文件尚不存在）
 */
function mt_backup_temp_path($dir) {
    do {
        $path = $dir . DIRECTORY_SEPARATOR . '.backup-' . getmypid() . '-' . bin2hex(random_bytes(6)) . '.tmp';
    } while (file_exists($path));

    return $path;
}

/**
 * 只清理本次备份使用的临时文件，绝不按通配符删除正式备份
 */
function mt_backup_remove_temp($path) {
    if (!is_string($path) || strpos(basename($path), '.backup-') !== 0) {
        return;
    }

    // 只删除本次临时主文件及其精确后缀，不使用通配符触碰正式备份。
    foreach (array('', '-journal', '-wal', '-shm') as $suffix) {
        $candidate = $path . $suffix;
        if (is_file($candidate)) {
            @unlink($candidate);
        }
    }
}

/**
 * 在独占锁内选择未占用的正式文件名并改名，避免并发备份相互覆盖。
 */
function mt_backup_finalize($work_path, $dir, $tag) {
    $lock = @fopen($dir . DIRECTORY_SEPARATOR . '.backup-finalize.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('无法锁定备份文件名');
    }

    $final_path = null;
    try {
        if (!@flock($lock, LOCK_EX)) {
            throw new RuntimeException('无法取得备份文件名锁');
        }

        $final_path = mt_backup_final_path($dir, $tag);
        if (!@rename($work_path, $final_path)) {
            throw new RuntimeException('无法将备份移动到正式文件');
        }
    } finally {
        if (is_resource($lock)) {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }
    }

    return $final_path;
}

/**
 * SQLite3 在线备份
 */
function mt_backup_with_sqlite3($source_file, $destination_file) {
    if (!class_exists('SQLite3') || !method_exists('SQLite3', 'backup')) {
        throw new RuntimeException('SQLite3::backup 不可用');
    }

    $source = null;
    $destination = null;

    try {
        $source = new SQLite3($source_file);
        $source->enableExceptions(true);
        if (method_exists($source, 'busyTimeout')) {
            $source->busyTimeout(5000);
        }

        $destination = new SQLite3($destination_file, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
        $destination->enableExceptions(true);
        $source->backup($destination);
    } finally {
        if ($destination instanceof SQLite3) {
            @$destination->close();
        }
        if ($source instanceof SQLite3) {
            @$source->close();
        }
    }
}

/**
 * 引用 SQLite 标识符，避免表名/列名中的引号、空格、点和保留字造成注入或语法错误。
 */
function mt_backup_quote_identifier($name) {
    $name = (string)$name;
    if (strpos($name, "\0") !== false) {
        throw new RuntimeException('SQLite 标识符包含非法空字符');
    }
    return '"' . str_replace('"', '""', $name) . '"';
}

/**
 * 获取可插入的普通列；新版本 SQLite 的生成列/隐藏列不参与 INSERT。
 */
function mt_backup_table_columns(PDO $source, $table) {
    $quoted_table = mt_backup_quote_identifier($table);
    $rows = array();

    try {
        $stmt = $source->query('PRAGMA table_xinfo(' . $quoted_table . ')');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
    } catch (PDOException $e) {
        // SQLite < 3.26 没有 table_xinfo，使用 table_info。
        $rows = array();
    }

    if (empty($rows)) {
        $stmt = $source->query('PRAGMA table_info(' . $quoted_table . ')');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
    }

    $columns = array();
    foreach ($rows as $row) {
        if (array_key_exists('hidden', $row) && (int)$row['hidden'] !== 0) {
            continue;
        }
        if (isset($row['name'])) {
            $columns[] = (string)$row['name'];
        }
    }

    return $columns;
}

/**
 * 将一行按源 SQLite 存储类型绑定到目标预编译语句。
 * 使用 CAST 保留 INTEGER / REAL / TEXT / BLOB 的存储类别。
 */
function mt_backup_bind_row(PDOStatement $stmt, array $values, array $types) {
    foreach ($values as $index => $value) {
        $type = $types[$index];
        $param = $index + 1;

        if ($type === 'null') {
            $stmt->bindValue($param, null, PDO::PARAM_NULL);
        } elseif ($type === 'integer') {
            $stmt->bindValue($param, (int)$value, PDO::PARAM_INT);
        } else {
            // PHP 7.3 PDO 会把空 BLOB 取成 null，但 typeof() 仍为 blob。
            if ($type === 'blob' && $value === null) {
                $value = '';
            }
            // BLOB 按原始字节字符串绑定，再由 CAST(? AS BLOB) 转为 BLOB。
            $stmt->bindValue($param, $value, PDO::PARAM_STR);
        }
    }
}

/**
 * 旧版 SQLite 的一致性逻辑备份：只读快照 + 流式逐行复制。
 *
 * 不复制主数据库文件，不执行任何源库写操作。目标使用单事务，失败回滚。
 */
function mt_backup_with_pdo_copy($source_file, $destination_file) {
    $source = null;
    $target = null;
    $source_started = false;

    try {
        $source = new PDO('sqlite:' . $source_file, null, null, array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ));
        $source->exec('PRAGMA query_only = ON');
        $source->exec('BEGIN');
        $source_started = true;

        // 第一次读取 sqlite_master 即建立一致性读快照；事务一直保持到数据复制结束。
        $schema_stmt = $source->query(
            "SELECT type, name, tbl_name, sql FROM sqlite_master "
            . "ORDER BY rowid"
        );
        $objects = $schema_stmt->fetchAll(PDO::FETCH_ASSOC);
        $schema_stmt->closeCursor();

        $tables = array();
        $indexes = array();
        $views = array();
        $triggers = array();
        $has_sequence = false;

        foreach ($objects as $object) {
            $name = (string)$object['name'];
            $type = (string)$object['type'];

            if ($name === 'sqlite_sequence') {
                $has_sequence = true;
                continue;
            }
            if (strpos($name, 'sqlite_') === 0 || $object['sql'] === null) {
                continue;
            }

            if ($type === 'table') {
                $tables[] = $object;
            } elseif ($type === 'index') {
                $indexes[] = $object;
            } elseif ($type === 'view') {
                $views[] = $object;
            } elseif ($type === 'trigger') {
                $triggers[] = $object;
            }
        }
        unset($objects);

        $target = new PDO('sqlite:' . $destination_file, null, null, array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ));
        $target->exec('PRAGMA foreign_keys = OFF');
        $target->beginTransaction();

        // 先建表，再导入数据；原始 CREATE SQL 保留主键、唯一约束、默认值等定义。
        foreach ($tables as $table) {
            $target->exec($table['sql']);
        }

        foreach ($tables as $table) {
            $table_name = (string)$table['name'];
            $quoted_table = mt_backup_quote_identifier($table_name);
            $columns = mt_backup_table_columns($source, $table_name);
            if (empty($columns)) {
                continue;
            }

            $quoted_columns = array();
            $select_parts = array();
            foreach ($columns as $column) {
                $quoted_column = mt_backup_quote_identifier($column);
                $quoted_columns[] = $quoted_column;
                $select_parts[] = $quoted_column;
                $select_parts[] = 'typeof(' . $quoted_column . ')';
            }

            $rows = $source->query(
                'SELECT ' . implode(', ', $select_parts) . ' FROM ' . $quoted_table
            );
            $insert_sql_prefix = 'INSERT INTO ' . $quoted_table
                . ' (' . implode(', ', $quoted_columns) . ') VALUES (';
            $current_signature = null;
            $insert_statement = null;

            while (($row = $rows->fetch(PDO::FETCH_NUM)) !== false) {
                $values = array();
                $types = array();
                foreach ($columns as $index => $column) {
                    $values[] = $row[$index * 2];
                    $types[] = strtolower((string)$row[$index * 2 + 1]);
                }

                $signature = implode('|', $types);
                if ($signature !== $current_signature || $insert_statement === null) {
                    $placeholders = array();
                    foreach ($types as $type) {
                        if ($type === 'null') {
                            $placeholders[] = '?';
                        } elseif (in_array($type, array('integer', 'real', 'text', 'blob'), true)) {
                            $placeholders[] = 'CAST(? AS ' . strtoupper($type) . ')';
                        } else {
                            $placeholders[] = '?';
                        }
                    }

                    $insert_statement = $target->prepare(
                        $insert_sql_prefix . implode(', ', $placeholders) . ')'
                    );
                    $current_signature = $signature;
                }

                mt_backup_bind_row($insert_statement, $values, $types);
                $insert_statement->execute();
            }

            $rows->closeCursor();
            $insert_statement = null;
            unset($rows);
        }

        // AUTOINCREMENT 的计数器可能大于当前最大 id，必须单独恢复。
        if ($has_sequence) {
            $sequence_stmt_check = $target->query(
                "SELECT 1 FROM sqlite_master WHERE type='table' AND name='sqlite_sequence'"
            );
            $sequence_exists = $sequence_stmt_check->fetchColumn();
            $sequence_stmt_check->closeCursor();

            if ($sequence_exists) {
                // sqlite_sequence.name 没有唯一约束，不能用 REPLACE，否则可能追加重复行。
                $target->exec('DELETE FROM sqlite_sequence');
                $sequence_rows = $source->query('SELECT name, seq FROM sqlite_sequence');
                $sequence_stmt = $target->prepare(
                    'INSERT INTO sqlite_sequence (name, seq) VALUES (?, ?)'
                );

                while (($sequence_row = $sequence_rows->fetch(PDO::FETCH_NUM)) !== false) {
                    $sequence_stmt->bindValue(1, $sequence_row[0], PDO::PARAM_STR);
                    $sequence_stmt->bindValue(2, (int)$sequence_row[1], PDO::PARAM_INT);
                    $sequence_stmt->execute();
                }
                $sequence_rows->closeCursor();
            }
        }

        // 数据导入后再建索引和触发器，避免逐行维护索引/触发业务副作用。
        foreach ($indexes as $object) {
            $target->exec($object['sql']);
        }
        foreach ($views as $object) {
            $target->exec($object['sql']);
        }
        foreach ($triggers as $object) {
            $target->exec($object['sql']);
        }

        $target->commit();

        if ($source->inTransaction()) {
            try {
                $source->rollBack();
            } catch (Throwable $ignored) {
                // 目标已提交，源只读事务将在连接关闭时释放。
            }
        }
        $source_started = false;
    } catch (Throwable $e) {
        if ($target instanceof PDO && $target->inTransaction()) {
            try {
                $target->rollBack();
            } catch (Throwable $rollback_error) {
                error_log('PDO 备份回滚失败：' . $rollback_error->getMessage());
            }
        }
        throw $e;
    } finally {
        if ($source instanceof PDO && $source_started && $source->inTransaction()) {
            try {
                $source->rollBack();
            } catch (Throwable $ignored) {
                // 只读事务释放失败不应覆盖原始备份异常。
            }
        }
        $target = null;
        $source = null;
    }
}

/**
 * 创建一份完整备份
 *
 * @param string $tag 文件名标记，如 manual / daily
 * @return array {path, filename, size}
 * @throws RuntimeException 失败时抛出，异常消息不含服务器绝对路径
 */
function mt_create_db_backup($tag = 'manual') {
    $work_path = null;

    try {
        $dir = mt_backup_dir(true);

        $tag = preg_replace('/[^\w-]+/', '-', (string)$tag);
        $tag = trim($tag, '-');
        if ($tag === '') {
            $tag = 'manual';
        }
        if (strlen($tag) > 40) {
            $tag = substr($tag, 0, 40);
        }

        global $db_config;
        $db_file = $db_config['file'] ?? dirname(__DIR__) . '/data/database.db';
        if (!is_file($db_file)) {
            throw new RuntimeException('主数据库文件不存在');
        }

        $work_path = mt_backup_temp_path($dir);
        $vacuum_error = null;

        // 独立连接：不受后台其他查询游标影响，也不修改主连接的 PRAGMA。
        $backup_pdo = new PDO('sqlite:' . $db_file, null, null, array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ));
        $version_stmt = $backup_pdo->query('SELECT sqlite_version()');
        $sqlite_version = (string)$version_stmt->fetchColumn();
        $version_stmt->closeCursor();

        if (version_compare($sqlite_version, '3.27.0', '>=')) {
            $quoted_path = $backup_pdo->quote($work_path);
            if ($quoted_path === false) {
                throw new RuntimeException('无法转义备份路径');
            }

            try {
                $backup_pdo->exec('VACUUM INTO ' . $quoted_path);
            } catch (Throwable $e) {
                // 某些环境虽满足版本号但禁用了 VACUUM INTO，继续尝试在线备份 API。
                $vacuum_error = $e;
                mt_backup_remove_temp($work_path);
            }
        }

        $backup_pdo = null;

        clearstatcache(true, $work_path);
        if (!is_file($work_path) || (int)@filesize($work_path) === 0) {
            mt_backup_remove_temp($work_path);
            $work_path = mt_backup_temp_path($dir);

            try {
                mt_backup_with_sqlite3($db_file, $work_path);
            } catch (Throwable $e) {
                error_log('SQLite3::backup 不可用或失败，改用 PDO 只读快照：' . $e->getMessage());
                if ($vacuum_error !== null) {
                    error_log('VACUUM INTO 备份失败：' . $vacuum_error->getMessage());
                }

                mt_backup_remove_temp($work_path);
                $work_path = mt_backup_temp_path($dir);
                mt_backup_with_pdo_copy($db_file, $work_path);
            }
        }

        clearstatcache(true, $work_path);
        $size = @filesize($work_path);
        if (!is_file($work_path) || $size === false || $size <= 0) {
            throw new RuntimeException('备份文件为空或未生成');
        }

        $final_path = mt_backup_finalize($work_path, $dir, $tag);
        $work_path = null;
        @chmod($final_path, 0600);

        clearstatcache(true, $final_path);
        $final_size = @filesize($final_path);
        if ($final_size !== false) {
            $size = (int)$final_size;
        }

        return array(
            'path' => $final_path,
            'filename' => basename($final_path),
            'size' => (int)$size,
        );
    } catch (Throwable $e) {
        mt_backup_remove_temp($work_path);
        error_log('数据库备份失败：' . $e->getMessage());
        throw new RuntimeException('数据库备份失败，请查看服务器错误日志。', 0, $e);
    }
}

/**
 * 最近备份列表（不返回绝对路径）
 *
 * @param int $limit
 * @return array
 */
function mt_list_db_backups($limit = 5) {
    $dir = mt_backup_dir();
    if (!is_dir($dir)) {
        return array();
    }

    $files = @scandir($dir);
    if ($files === false) {
        return array();
    }

    $backups = array();
    foreach ($files as $filename) {
        if (!preg_match('/^database-[\w-]+\.db$/', $filename)) {
            continue;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path)) {
            continue;
        }

        $mtime = @filemtime($path);
        $size = @filesize($path);
        if ($mtime === false || $size === false) {
            continue;
        }

        $backups[] = array(
            'filename' => $filename,
            'size' => (int)$size,
            'mtime' => (int)$mtime,
        );
    }

    usort($backups, function ($a, $b) {
        if ($a['mtime'] === $b['mtime']) {
            return strcmp($b['filename'], $a['filename']);
        }
        return $b['mtime'] - $a['mtime'];
    });

    $limit = max(1, (int)$limit);
    return array_slice($backups, 0, $limit);
}

/**
 * 清理备份目录，按 mtime 保留最新 $keep 份（手动 + 自动混排，不区分 tag）。
 *
 * @param string $dir 备份目录
 * @param int    $keep 保留最新 N 份
 */
function mt_prune_backups_total($dir, $keep = 20) {
    $files = @glob($dir . DIRECTORY_SEPARATOR . 'database-*.db');
    if ($files === false) {
        return;
    }

    $backups = array();
    foreach ($files as $path) {
        $filename = basename($path);
        if (!preg_match('/^database-[\w-]+\.db$/', $filename) || !is_file($path)) {
            continue;
        }
        $mtime = @filemtime($path);
        if ($mtime === false) {
            continue;
        }
        $backups[] = array('path' => $path, 'filename' => $filename, 'mtime' => (int)$mtime);
    }

    usort($backups, function ($a, $b) {
        if ($a['mtime'] === $b['mtime']) {
            return strcmp($b['filename'], $a['filename']);
        }
        return $b['mtime'] - $a['mtime'];
    });

    $keep = max(1, (int)$keep);
    $old_backups = array_slice($backups, $keep);
    foreach ($old_backups as $backup) {
        if (!@unlink($backup['path'])) {
            error_log('无法清理旧数据库备份：' . $backup['filename']);
        }
    }
}

/**
 * 每周首次访问后台时最多创建一份自动备份。异常只记录日志，不影响后台访问。
 * 手动备份走 mt_create_db_backup('manual')，不受本函数限制；两者都会纳入 20 份总保留。
 *
 * @return bool 本次是否创建成功
 */
function maybe_weekly_backup() {
    $lock = null;

    try {
        $dir = mt_backup_dir(true);
        $marker = $dir . DIRECTORY_SEPARATOR . '.last-weekly';
        $week_key = date('Y-W');

        $last = @file_get_contents($marker);
        if ($last !== false && trim($last) === $week_key) {
            return false;
        }

        $lock = @fopen($dir . DIRECTORY_SEPARATOR . '.weekly.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('无法打开每周备份锁');
        }
        if (!@flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            $lock = null;
            return false;
        }

        // 拿到锁后再次检查，避免并发请求重复备份。
        clearstatcache(true, $marker);
        $last = @file_get_contents($marker);
        if ($last !== false && trim($last) === $week_key) {
            @flock($lock, LOCK_UN);
            fclose($lock);
            $lock = null;
            return false;
        }

        mt_create_db_backup('weekly');

        if (@file_put_contents($marker, $week_key . "\n", LOCK_EX) === false) {
            error_log('每周数据库备份已生成，但 .last-weekly 标记写入失败；下一次进入仍会尝试创建。');
        }

        mt_prune_backups_total($dir, 20);

        @flock($lock, LOCK_UN);
        fclose($lock);
        $lock = null;
        return true;
    } catch (Throwable $e) {
        error_log('每周数据库备份未完成：' . $e->getMessage());
        if (is_resource($lock)) {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }
        return false;
    }
}

/**
 * 备份文件大小的显示格式
 */
function mt_format_backup_size($bytes) {
    $bytes = max(0, (int)$bytes);
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}
