-- Apply once after the base schema and existing migrations.
-- Additive only: existing users and conversions are retained and assigned Free.

CREATE TABLE subscription_plans (
    plan_code VARCHAR(20) NOT NULL PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    price_currency CHAR(3) NOT NULL DEFAULT 'JOD',
    price_is_tentative TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO subscription_plans (plan_code, name, price, price_currency, price_is_tentative, is_active)
VALUES
    ('free', 'Free', 0.00, 'JOD', 0, 1),
    ('pro', 'Pro', 5.00, 'JOD', 1, 1);

CREATE TABLE subscription_plan_entitlements (
    plan_code VARCHAR(20) NOT NULL,
    feature_code VARCHAR(50) NOT NULL,
    numeric_limit INT UNSIGNED NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (plan_code, feature_code),
    CONSTRAINT fk_plan_entitlements_plan
        FOREIGN KEY (plan_code) REFERENCES subscription_plans(plan_code) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO subscription_plan_entitlements (plan_code, feature_code, numeric_limit, is_enabled)
VALUES
    ('free', 'conversion_history', 50, 1),
    ('free', 'favorite_currencies', 3, 1),
    ('free', 'price_alerts', 0, 0),
    ('free', 'historical_charts', NULL, 0),
    ('free', 'advanced_statistics', NULL, 0),
    ('pro', 'conversion_history', NULL, 1),
    ('pro', 'favorite_currencies', 20, 1),
    ('pro', 'price_alerts', 20, 1),
    ('pro', 'historical_charts', NULL, 1),
    ('pro', 'advanced_statistics', NULL, 1);

ALTER TABLE users
    ADD COLUMN plan_code VARCHAR(20) NOT NULL DEFAULT 'free',
    ADD INDEX idx_users_plan_code (plan_code),
    ADD CONSTRAINT fk_users_subscription_plan
        FOREIGN KEY (plan_code) REFERENCES subscription_plans(plan_code) ON DELETE RESTRICT;

CREATE TABLE user_plan_assignments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    plan_code VARCHAR(20) NOT NULL,
    starts_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ends_at DATETIME NULL,
    assignment_source VARCHAR(32) NOT NULL DEFAULT 'system',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_plan_assignment_history (user_id, starts_at, id),
    CONSTRAINT fk_user_plan_assignments_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_plan_assignments_plan
        FOREIGN KEY (plan_code) REFERENCES subscription_plans(plan_code) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT INTO user_plan_assignments (user_id, plan_code, starts_at, assignment_source)
SELECT id, plan_code, created_at, 'migration' FROM users;
