-- Apply once to an existing database. Existing users retain all data and default to USD.
ALTER TABLE users
    ADD COLUMN preferred_currency CHAR(3) NOT NULL DEFAULT 'USD';
