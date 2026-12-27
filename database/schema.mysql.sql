-- 客资跟进管理系统（MySQL 5.7+ / 8.0）
CREATE TABLE departments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(50) NOT NULL,
    code VARCHAR(50) DEFAULT NULL,
    leader_id INT UNSIGNED DEFAULT NULL,
    created_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_departments_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE roles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(50) NOT NULL,
    code VARCHAR(50) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    permissions TEXT,
    is_system TINYINT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT NULL,
    updated_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL,
    password VARCHAR(255) NOT NULL,
    real_name VARCHAR(50) NOT NULL,
    phone VARCHAR(30) DEFAULT NULL,
    email VARCHAR(100) DEFAULT NULL,
    role_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED DEFAULT NULL,
    status TINYINT NOT NULL DEFAULT 1,
    max_claim_per_day INT DEFAULT NULL,
    remark VARCHAR(255) DEFAULT NULL,
    last_login_at DATETIME DEFAULT NULL,
    login_fails INT NOT NULL DEFAULT 0,
    locked_until DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT NULL,
    updated_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_users_username (username),
    KEY idx_users_department (department_id),
    KEY idx_users_role (role_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    contact VARCHAR(50) DEFAULT NULL,
    phone VARCHAR(30) DEFAULT NULL,
    phone_province VARCHAR(30) DEFAULT NULL COMMENT '号码归属地省份',
    phone_city VARCHAR(50) DEFAULT NULL COMMENT '号码归属地城市',
    wechat VARCHAR(50) DEFAULT NULL,
    email VARCHAR(100) DEFAULT NULL,
    company VARCHAR(120) DEFAULT NULL,
    industry VARCHAR(60) DEFAULT NULL,
    region VARCHAR(60) DEFAULT NULL,
    source VARCHAR(50) DEFAULT NULL,
    intent VARCHAR(4) DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'new',
    priority VARCHAR(20) NOT NULL DEFAULT 'medium',
    deal_amount DECIMAL(12,2) DEFAULT NULL COMMENT '成交金额',
    tags VARCHAR(255) DEFAULT NULL,
    assigned_to INT UNSIGNED DEFAULT NULL,
    assigned_at DATETIME DEFAULT NULL,
    department_id INT UNSIGNED DEFAULT NULL,
    last_follow_at DATETIME DEFAULT NULL,
    next_follow_at DATETIME DEFAULT NULL,
    follow_count INT NOT NULL DEFAULT 0,
    created_by INT UNSIGNED DEFAULT NULL,
    remark TEXT,
    created_at DATETIME DEFAULT NULL,
    updated_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_customers_assigned (assigned_to),
    KEY idx_customers_phone (phone),
    KEY idx_customers_status (status),
    KEY idx_customers_department (department_id),
    KEY idx_customers_source (source),
    KEY idx_customers_created (created_at),
    KEY idx_customers_phone_province (phone_province),
    KEY idx_customers_phone_city (phone_city)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE followups (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    follow_at DATETIME NOT NULL,
    follow_type VARCHAR(30) DEFAULT NULL,
    status_after VARCHAR(20) DEFAULT NULL,
    intent VARCHAR(4) DEFAULT NULL,
    source VARCHAR(50) DEFAULT NULL,
    content TEXT,
    next_follow_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_followups_customer (customer_id),
    KEY idx_followups_user (user_id),
    KEY idx_followups_time (follow_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NOT NULL,
    action VARCHAR(30) NOT NULL,
    from_user INT UNSIGNED DEFAULT NULL,
    to_user INT UNSIGNED DEFAULT NULL,
    from_status VARCHAR(20) DEFAULT NULL,
    to_status VARCHAR(20) DEFAULT NULL,
    operator_id INT UNSIGNED DEFAULT NULL,
    operator_name VARCHAR(50) DEFAULT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    created_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_customer_logs_customer (customer_id),
    KEY idx_customer_logs_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE operation_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED DEFAULT NULL,
    username VARCHAR(50) DEFAULT NULL,
    module VARCHAR(50) DEFAULT NULL,
    action VARCHAR(50) DEFAULT NULL,
    target_type VARCHAR(50) DEFAULT NULL,
    target_id INT DEFAULT NULL,
    detail TEXT,
    ip VARCHAR(64) DEFAULT NULL,
    created_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_operation_logs_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE settings (
    skey VARCHAR(100) NOT NULL,
    svalue TEXT NOT NULL,
    updated_by INT UNSIGNED DEFAULT NULL,
    updated_at DATETIME DEFAULT NULL,
    PRIMARY KEY (skey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE login_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED DEFAULT NULL,
    username VARCHAR(120) DEFAULT NULL,
    channel VARCHAR(20) DEFAULT NULL,
    success TINYINT NOT NULL DEFAULT 0,
    reason TEXT,
    ip VARCHAR(64) DEFAULT NULL,
    user_agent TEXT,
    created_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_login_logs_username (username),
    KEY idx_login_logs_channel (channel),
    KEY idx_login_logs_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE call_recordings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED DEFAULT NULL,
    user_id INT UNSIGNED NOT NULL,
    call_id VARCHAR(120) DEFAULT NULL,
    phone VARCHAR(30) DEFAULT NULL,
    direction VARCHAR(20) NOT NULL DEFAULT 'outbound',
    call_time DATETIME NOT NULL,
    duration INT NOT NULL DEFAULT 0,
    file_path TEXT NOT NULL,
    file_size INT NOT NULL DEFAULT 0,
    mime_type VARCHAR(120) DEFAULT NULL,
    transcript TEXT,
    analysis TEXT,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    error TEXT,
    followup_id INT UNSIGNED DEFAULT NULL,
    created_at DATETIME DEFAULT NULL,
    updated_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_call_recordings_customer (customer_id),
    KEY idx_call_recordings_user (user_id),
    KEY idx_call_recordings_status (status),
    KEY idx_call_recordings_phone (phone),
    KEY idx_call_recordings_call_id (call_id),
    KEY idx_call_recordings_time (call_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    token VARCHAR(64) NOT NULL,
    client VARCHAR(120) DEFAULT NULL,
    created_at DATETIME DEFAULT NULL,
    last_used_at DATETIME DEFAULT NULL,
    expires_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_user_tokens_token (token),
    KEY idx_user_tokens_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE products (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    code VARCHAR(60) DEFAULT NULL,
    category VARCHAR(60) DEFAULT NULL,
    unit VARCHAR(20) DEFAULT '套',
    price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status TINYINT NOT NULL DEFAULT 1,
    description TEXT,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at DATETIME DEFAULT NULL,
    updated_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_products_status (status),
    KEY idx_products_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE contracts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    contract_no VARCHAR(60) NOT NULL,
    title VARCHAR(160) NOT NULL,
    customer_id INT UNSIGNED DEFAULT NULL,
    owner_id INT UNSIGNED DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    sign_date DATE DEFAULT NULL,
    start_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    remark TEXT,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at DATETIME DEFAULT NULL,
    updated_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_contracts_no (contract_no),
    KEY idx_contracts_customer (customer_id),
    KEY idx_contracts_owner (owner_id),
    KEY idx_contracts_status (status),
    KEY idx_contracts_end_date (end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE contract_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    contract_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED DEFAULT NULL,
    product_name VARCHAR(120) NOT NULL,
    unit VARCHAR(20) DEFAULT '套',
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    quantity DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (id),
    KEY idx_contract_items_contract (contract_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE custom_fields (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    field_key VARCHAR(64) NOT NULL,
    label VARCHAR(80) NOT NULL,
    field_type VARCHAR(20) NOT NULL DEFAULT 'text',
    options TEXT,
    placeholder VARCHAR(160) DEFAULT NULL,
    is_required TINYINT NOT NULL DEFAULT 0,
    show_in_list TINYINT NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    status TINYINT NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT NULL,
    updated_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_custom_fields_key (field_key),
    KEY idx_custom_fields_status (status, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_custom_values (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NOT NULL,
    field_id INT UNSIGNED NOT NULL,
    value TEXT,
    updated_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_customer_field (customer_id, field_id),
    KEY idx_customer_custom_values_customer (customer_id),
    KEY idx_customer_custom_values_field (field_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
