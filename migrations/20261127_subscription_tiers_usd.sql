-- Apply once after 20261127_subscription_plans_assignment_start_correction.sql.
-- Adds USD billing options and Premium without changing users or assignment history.

ALTER TABLE subscription_plans
    MODIFY COLUMN price_currency CHAR(3) NOT NULL DEFAULT 'USD',
    ADD COLUMN requires_expiration TINYINT(1) NOT NULL DEFAULT 1 AFTER is_active;

UPDATE subscription_plans
   SET price = 0.00, price_currency = 'USD', price_is_tentative = 0, requires_expiration = 0
 WHERE plan_code = 'free';

UPDATE subscription_plans
   SET price = 5.00, price_currency = 'USD', requires_expiration = 1
 WHERE plan_code = 'pro';

INSERT INTO subscription_plans
    (plan_code, name, price, price_currency, price_is_tentative, is_active, requires_expiration)
VALUES
    ('premium', 'Premium', 15.00, 'USD', 1, 1, 1);

CREATE TABLE subscription_plan_prices (
    plan_code VARCHAR(20) NOT NULL,
    billing_interval ENUM('monthly', 'annual') NOT NULL,
    duration_days SMALLINT UNSIGNED NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'USD',
    PRIMARY KEY (plan_code, billing_interval),
    CONSTRAINT fk_plan_prices_plan
        FOREIGN KEY (plan_code) REFERENCES subscription_plans(plan_code) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE user_plan_assignments
    ADD COLUMN billing_interval ENUM('monthly', 'annual') NULL AFTER plan_code,
    ADD COLUMN duration_days SMALLINT UNSIGNED NULL AFTER billing_interval;

INSERT INTO subscription_plan_prices (plan_code, billing_interval, duration_days, price, currency)
VALUES
    ('free', 'monthly', 30, 0.00, 'USD'),
    ('free', 'annual', 365, 0.00, 'USD'),
    ('pro', 'monthly', 30, 5.00, 'USD'),
    ('pro', 'annual', 365, 48.00, 'USD'),
    ('premium', 'monthly', 30, 15.00, 'USD'),
    ('premium', 'annual', 365, 144.00, 'USD');

INSERT INTO subscription_plan_entitlements (plan_code, feature_code, numeric_limit, is_enabled)
VALUES
    ('free', 'crypto_access', NULL, 0),
    ('free', 'gold_virtual_purchase', NULL, 0),
    ('pro', 'crypto_access', NULL, 1),
    ('pro', 'gold_virtual_purchase', NULL, 0),
    ('premium', 'conversion_history', NULL, 1),
    ('premium', 'favorite_currencies', 20, 1),
    ('premium', 'price_alerts', 20, 1),
    ('premium', 'historical_charts', NULL, 1),
    ('premium', 'advanced_statistics', NULL, 1),
    ('premium', 'crypto_access', NULL, 1),
    ('premium', 'gold_virtual_purchase', NULL, 1);
