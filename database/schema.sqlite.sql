-- 客资跟进管理系统（SQLite）
CREATE TABLE departments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    code TEXT,
    leader_id INTEGER,
    created_at TEXT
);

CREATE TABLE roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    code TEXT NOT NULL UNIQUE,
    description TEXT,
    permissions TEXT NOT NULL DEFAULT '[]',
    is_system INTEGER NOT NULL DEFAULT 0,
    created_at TEXT,
    updated_at TEXT
);

CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE,
    password TEXT NOT NULL,
    real_name TEXT NOT NULL,
    phone TEXT,
    email TEXT,
    role_id INTEGER NOT NULL,
    department_id INTEGER,
    status INTEGER NOT NULL DEFAULT 1,
    max_claim_per_day INTEGER,
    remark TEXT,
    last_login_at TEXT,
    login_fails INTEGER NOT NULL DEFAULT 0,
    locked_until TEXT,
    created_at TEXT,
    updated_at TEXT
);

CREATE TABLE customers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    contact TEXT,
    phone TEXT,
    phone_province TEXT,           -- 由号码号段识别的归属地省份
    phone_city TEXT,               -- 由号码号段识别的归属地城市
    wechat TEXT,
    email TEXT,
    company TEXT,
    industry TEXT,
    region TEXT,
    source TEXT,
    intent TEXT,
    status TEXT NOT NULL DEFAULT 'new',
    priority TEXT NOT NULL DEFAULT 'medium',
    deal_amount NUMERIC,           -- 成交金额（状态为已成交时填写）
    tags TEXT,
    assigned_to INTEGER,
    assigned_at TEXT,
    department_id INTEGER,
    last_follow_at TEXT,
    next_follow_at TEXT,
    follow_count INTEGER NOT NULL DEFAULT 0,
    created_by INTEGER,
    remark TEXT,
    created_at TEXT,
    updated_at TEXT
);

CREATE TABLE followups (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    follow_at TEXT NOT NULL,
    follow_type TEXT,
    status_after TEXT,
    intent TEXT,
    source TEXT,
    content TEXT,
    next_follow_at TEXT,
    created_at TEXT
);

CREATE TABLE customer_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_id INTEGER NOT NULL,
    action TEXT NOT NULL,
    from_user INTEGER,
    to_user INTEGER,
    from_status TEXT,
    to_status TEXT,
    operator_id INTEGER,
    operator_name TEXT,
    reason TEXT,
    created_at TEXT
);

CREATE TABLE operation_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    username TEXT,
    module TEXT,
    action TEXT,
    target_type TEXT,
    target_id INTEGER,
    detail TEXT,
    ip TEXT,
    created_at TEXT
);

-- 系统参数（键值对）：管理员后台可调整的业务规则
CREATE TABLE settings (
    skey TEXT PRIMARY KEY,
    svalue TEXT NOT NULL,
    updated_by INTEGER,
    updated_at TEXT
);

-- 通话录音：App 端上传，后台可查看并接入 AI 分析
CREATE TABLE login_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    username TEXT,
    channel TEXT,
    success INTEGER NOT NULL DEFAULT 0,
    reason TEXT,
    ip TEXT,
    user_agent TEXT,
    created_at TEXT
);

CREATE TABLE call_recordings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_id INTEGER,
    user_id INTEGER NOT NULL,
    call_id TEXT,
    phone TEXT,
    direction TEXT NOT NULL DEFAULT 'outbound',
    call_time TEXT NOT NULL,
    duration INTEGER NOT NULL DEFAULT 0,
    file_path TEXT NOT NULL,
    file_size INTEGER NOT NULL DEFAULT 0,
    mime_type TEXT,
    transcript TEXT,
    analysis TEXT,
    status TEXT NOT NULL DEFAULT 'pending',
    error TEXT,
    followup_id INTEGER,
    created_at TEXT,
    updated_at TEXT
);

CREATE TABLE user_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    token TEXT NOT NULL UNIQUE,
    client TEXT,
    created_at TEXT,
    last_used_at TEXT,
    expires_at TEXT
);

CREATE INDEX idx_user_tokens_user ON user_tokens (user_id);
CREATE INDEX idx_customers_assigned ON customers (assigned_to);
CREATE INDEX idx_customers_phone ON customers (phone);
CREATE INDEX idx_customers_status ON customers (status);
CREATE INDEX idx_customers_department ON customers (department_id);
CREATE INDEX idx_customers_source ON customers (source);
CREATE INDEX idx_customers_created ON customers (created_at);
CREATE INDEX idx_customers_phone_province ON customers (phone_province);
CREATE INDEX idx_customers_phone_city ON customers (phone_city);
CREATE INDEX idx_followups_customer ON followups (customer_id);
CREATE INDEX idx_followups_user ON followups (user_id);
CREATE INDEX idx_followups_time ON followups (follow_at);
CREATE INDEX idx_customer_logs_customer ON customer_logs (customer_id);
CREATE INDEX idx_customer_logs_action ON customer_logs (action, created_at);
CREATE INDEX idx_operation_logs_user ON operation_logs (user_id, created_at);
