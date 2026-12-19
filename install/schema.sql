-- ============================================================
-- /install/schema.sql — 数据库建表语句
-- SQLite 专用，5 张表
-- ============================================================

DROP TABLE IF EXISTS meitu_users;
DROP TABLE IF EXISTS meitu_options;
DROP TABLE IF EXISTS meitu_posts;
DROP TABLE IF EXISTS meitu_images;
DROP TABLE IF EXISTS meitu_ads;
DROP TABLE IF EXISTS sqlite_sequence;

CREATE TABLE meitu_users (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    username   TEXT    NOT NULL,
    password   TEXT    NOT NULL,
    nickname   TEXT    NOT NULL,
    email      TEXT    NOT NULL,
    created_at TEXT    NOT NULL
);

CREATE TABLE meitu_options (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    opt_key   TEXT    NOT NULL UNIQUE,
    opt_value TEXT,
    opt_desc  TEXT    NOT NULL DEFAULT ''
);

CREATE TABLE meitu_posts (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    post_title   TEXT,
    post_status  INTEGER,
    created_at   TEXT,
    post_date    TEXT
);

CREATE TABLE meitu_images (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id    INTEGER,
    img_url    TEXT,
    img_title  TEXT,
    img_alt    TEXT,
    img_sort   INTEGER,
    created_at TEXT
);

CREATE TABLE meitu_ads (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    ad_img       TEXT    NOT NULL,
    ad_url       TEXT    NOT NULL,
    ad_position  TEXT    NOT NULL,
    ad_sort      INTEGER NOT NULL,
    ad_status    INTEGER NOT NULL,
    created_at   TEXT    NOT NULL,
    ad_id        TEXT
);

-- ========== 查询索引（IF NOT EXISTS 也兼容旧库增量创建）==========
CREATE INDEX IF NOT EXISTS idx_images_post_sort
    ON meitu_images(post_id, img_sort, id);
CREATE INDEX IF NOT EXISTS idx_posts_status_date
    ON meitu_posts(post_status, post_date DESC, id DESC);
CREATE INDEX IF NOT EXISTS idx_ads_position_status_sort
    ON meitu_ads(ad_position, ad_status, ad_sort);
