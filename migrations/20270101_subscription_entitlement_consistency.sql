-- Apply after 20261127_subscription_tiers_usd.sql.
-- Repeatable upsert: preserve users, assignments, prices, and durations.
INSERT INTO subscription_plan_entitlements (plan_code, feature_code, numeric_limit, is_enabled)
VALUES
    ('free', 'conversion_history', NULL, 1),
    ('free', 'favorite_currencies', 3, 1),
    ('free', 'price_alerts', 0, 0),
    ('free', 'historical_charts', NULL, 0),
    ('free', 'advanced_statistics', NULL, 0),
    ('free', 'crypto_access', NULL, 0),
    ('free', 'gold_virtual_purchase', NULL, 0),
    ('pro', 'conversion_history', NULL, 1),
    ('pro', 'favorite_currencies', 20, 1),
    ('pro', 'price_alerts', 20, 1),
    ('pro', 'historical_charts', NULL, 1),
    ('pro', 'advanced_statistics', NULL, 1),
    ('pro', 'crypto_access', NULL, 1),
    ('pro', 'gold_virtual_purchase', NULL, 0),
    ('premium', 'conversion_history', NULL, 1),
    ('premium', 'favorite_currencies', 20, 1),
    ('premium', 'price_alerts', 20, 1),
    ('premium', 'historical_charts', NULL, 1),
    ('premium', 'advanced_statistics', NULL, 1),
    ('premium', 'crypto_access', NULL, 1),
    ('premium', 'gold_virtual_purchase', NULL, 1)
ON DUPLICATE KEY UPDATE
    numeric_limit = VALUES(numeric_limit),
    is_enabled = VALUES(is_enabled);
