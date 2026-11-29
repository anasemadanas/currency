-- Apply once after 20261127_subscription_plans.sql.
-- Correct only active Free assignments seeded by that migration whose start
-- date still matches the user's account creation date.
UPDATE user_plan_assignments AS a
JOIN users AS u ON u.id = a.user_id
SET a.starts_at = a.created_at
WHERE a.assignment_source = 'migration'
  AND a.plan_code = 'free'
  AND a.ends_at IS NULL
  AND a.starts_at = u.created_at
  AND a.starts_at <> a.created_at;
