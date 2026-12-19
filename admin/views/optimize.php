<?php
/**
 * 清理优化 —— 视图
 * 变量由控制器 admin/optimize.php 准备：$msg
 * GET 参数 e 按原逻辑用于错误提示
 */
if (!defined('MEITU_ADMIN')) exit;
?>
            <?php if ($msg): ?>
            <div class="msg-ok"><?php echo e($msg); ?></div>
            <?php endif; ?>

            <?php if (isset($_GET['e'])): ?>
            <div class="msg-err"><?php echo e($_GET['e']); ?></div>
            <?php endif; ?>

            <!-- tmp 临时文件 -->
            <div class="wp-card" id="opt-tmp">
                <div class="wp-card-head">
                    <h2><i class="iconfont icon-image-phone"></i> uploads/tmp 临时文件</h2>
                    <p>图片上传后没发布就离开产生的临时文件</p>
                </div>
                <div class="wp-form">
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label>操作</label></th>
                            <td>
                                <div class="opt-actions">
                                    <button type="button" id="scan-tmp" class="button button-secondary">
                                        <i class="iconfont icon-search"></i> 扫描
                                    </button>
                                    <span class="opt-loader" id="loader-tmp"></span>
                                    <span class="opt-after-scan" id="after-tmp">
                                        <select class="cutoff-select" aria-label="清理时间范围">
                                            <option value="0">全部</option>
                                            <option value="1">1 小时前</option>
                                            <option value="6">6 小时前</option>
                                            <option value="24" selected>24 小时前</option>
                                            <option value="168">7 天前</option>
                                        </select>
                                        <button type="button" id="clean-tmp" class="button button-danger">
                                            <i class="iconfont icon-trash"></i> 清理
                                        </button>
                                    </span>
                                </div>
                                <div class="opt-card-foot">
                                    <div class="scan-result" id="result-tmp">
                                        <div><span class="num" data-field="count">-</span><span class="unit">个</span></div>
                                        <div><span class="num" data-field="size_mb">-</span><span class="unit">MB</span></div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- 空草稿 -->
            <div class="wp-card" id="opt-drafts">
                <div class="wp-card-head">
                    <h2><i class="iconfont icon-Write"></i> 空草稿</h2>
                    <p>标题为空且没有图片的草稿（有内容的不会动）</p>
                </div>
                <div class="wp-form">
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label>操作</label></th>
                            <td>
                                <div class="opt-actions">
                                    <button type="button" id="scan-drafts" class="button button-secondary">
                                        <i class="iconfont icon-search"></i> 扫描
                                    </button>
                                    <span class="opt-loader" id="loader-drafts"></span>
                                    <span class="opt-after-scan" id="after-drafts">
                                        <button type="button" id="clean-drafts" class="button button-danger">
                                            <i class="iconfont icon-trash"></i> 清理
                                        </button>
                                    </span>
                                </div>
                                <div class="opt-card-foot">
                                    <div class="scan-result" id="result-drafts">
                                        <div><span class="num" data-field="count">-</span><span class="unit">篇</span></div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- 孤儿磁盘文件 -->
            <div class="wp-card" id="opt-orphan-files">
                <div class="wp-card-head">
                    <h2><i class="iconfont icon-cipan"></i> 孤儿磁盘文件</h2>
                    <p>磁盘上有但数据库没记录的文件（uploads/tmp/ 不动）</p>
                </div>
                <div class="wp-form">
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label>操作</label></th>
                            <td>
                                <div class="opt-actions">
                                    <button type="button" id="scan-orphan-files" class="button button-secondary">
                                        <i class="iconfont icon-search"></i> 扫描
                                    </button>
                                    <span class="opt-loader" id="loader-orphan-files"></span>
                                    <span class="opt-after-scan" id="after-orphan-files">
                                        <button type="button" id="clean-orphan-files" class="button button-danger">
                                            <i class="iconfont icon-trash"></i> 清理
                                        </button>
                                    </span>
                                </div>
                                <div class="opt-card-foot">
                                    <div class="scan-result" id="result-orphan-files">
                                        <div><span class="num" data-field="count">-</span><span class="unit">个</span></div>
                                        <div><span class="num" data-field="size_mb">-</span><span class="unit">MB</span></div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- 失效图片记录 -->
            <div class="wp-card" id="opt-orphan-records">
                <div class="wp-card-head">
                    <h2><i class="iconfont icon-yishixiao"></i> 失效图片记录</h2>
                    <p>数据库有图片记录但磁盘上文件不存在的条目</p>
                </div>
                <div class="wp-form">
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label>操作</label></th>
                            <td>
                                <div class="opt-actions">
                                    <button type="button" id="scan-orphan-records" class="button button-secondary">
                                        <i class="iconfont icon-search"></i> 扫描
                                    </button>
                                    <span class="opt-loader" id="loader-orphan-records"></span>
                                    <span class="opt-after-scan" id="after-orphan-records">
                                        <button type="button" id="clean-orphan-records" class="button button-danger">
                                            <i class="iconfont icon-trash"></i> 清理
                                        </button>
                                    </span>
                                </div>
                                <div class="opt-card-foot">
                                    <div class="scan-result" id="result-orphan-records">
                                        <div><span class="num" data-field="count">-</span><span class="unit">条</span></div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- 数据库 VACUUM -->
            <div class="wp-card" id="opt-db">
                <div class="wp-card-head">
                    <h2><i class="iconfont icon-database"></i> 数据库 VACUUM</h2>
                    <p>删除数据后 SQLite 不会自动缩小文件。VACUUM 重建消除碎片（执行时请不要关页面）</p>
                </div>
                <div class="wp-form">
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label>操作</label></th>
                            <td>
                                <div class="opt-actions">
                                    <button type="button" id="scan-db" class="button button-secondary">
                                        <i class="iconfont icon-search"></i> 查看大小
                                    </button>
                                    <span class="opt-loader" id="loader-db"></span>
                                    <span class="opt-after-scan" id="after-db">
                                        <button type="button" id="clean-db" class="button button-primary">
                                            <i class="iconfont icon-save"></i> 执行 VACUUM
                                        </button>
                                    </span>
                                </div>
                                <div class="opt-card-foot">
                                    <div class="scan-result" id="result-db">
                                        <div><span class="num" data-field="size_kb">-</span><span class="unit">KB</span></div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
