CREATE TABLE IF NOT EXISTS shopify_stores (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    shop_domain VARCHAR(255) NOT NULL,
    shop_gid VARCHAR(100) NULL,
    access_token_encrypted MEDIUMTEXT NOT NULL,
    scopes TEXT NULL,
    rutery_api_key_encrypted MEDIUMTEXT NULL,
    rutery_webhook_secret_encrypted MEDIUMTEXT NULL,
    carrier_service_gid VARCHAR(100) NULL,
    carrier_token_hash CHAR(64) NOT NULL,
    carrier_token_encrypted MEDIUMTEXT NOT NULL,
    rutery_webhook_token_hash CHAR(64) NOT NULL,
    rutery_webhook_token_encrypted MEDIUMTEXT NOT NULL,
    rutery_subscription_id BIGINT UNSIGNED NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    installed_at DATETIME NOT NULL,
    uninstalled_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_shopify_domain (shop_domain),
    UNIQUE KEY uq_carrier_token (carrier_token_hash),
    UNIQUE KEY uq_rutery_token (rutery_webhook_token_hash),
    KEY idx_shopify_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_oauth_states (
    state_hash CHAR(64) NOT NULL,
    shop_domain VARCHAR(255) NOT NULL,
    session_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (state_hash),
    KEY idx_oauth_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_webhook_queue (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    shop_id BIGINT UNSIGNED NOT NULL,
    webhook_id VARCHAR(100) NOT NULL,
    topic VARCHAR(100) NOT NULL,
    payload_encrypted MEDIUMTEXT NULL,
    status ENUM('queued','processing','done','failed') NOT NULL DEFAULT 'queued',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME NOT NULL,
    locked_at DATETIME NULL,
    last_error VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_shopify_webhook (shop_id, webhook_id),
    KEY idx_shopify_queue (status, next_attempt_at),
    CONSTRAINT fk_shopify_queue_store FOREIGN KEY (shop_id) REFERENCES shopify_stores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    shop_id BIGINT UNSIGNED NOT NULL,
    shopify_order_id BIGINT UNSIGNED NOT NULL,
    shopify_order_gid VARCHAR(100) NULL,
    external_code VARCHAR(100) NOT NULL,
    rutery_order_id BIGINT UNSIGNED NULL,
    tracking_url VARCHAR(500) NULL,
    delivery_status VARCHAR(32) NOT NULL DEFAULT 'pending',
    delivery_status_rank SMALLINT NOT NULL DEFAULT 0,
    delivery_updated_at DATETIME NULL,
    last_error VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_shopify_order (shop_id, shopify_order_id),
    UNIQUE KEY uq_shopify_external_code (shop_id, external_code),
    CONSTRAINT fk_shopify_order_store FOREIGN KEY (shop_id) REFERENCES shopify_stores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_rutery_webhooks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    shop_id BIGINT UNSIGNED NOT NULL,
    rutery_webhook_id BIGINT UNSIGNED NOT NULL,
    event_name VARCHAR(80) NOT NULL,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rutery_webhook (shop_id, rutery_webhook_id),
    CONSTRAINT fk_rutery_webhook_store FOREIGN KEY (shop_id) REFERENCES shopify_stores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_privacy_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    shop_id BIGINT UNSIGNED NOT NULL,
    topic VARCHAR(80) NOT NULL,
    subject_id VARCHAR(100) NULL,
    status ENUM('received','action_required','completed') NOT NULL DEFAULT 'action_required',
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_privacy_status (status, received_at),
    CONSTRAINT fk_privacy_store FOREIGN KEY (shop_id) REFERENCES shopify_stores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
