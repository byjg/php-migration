-- @description: Outside a transaction, as PostgreSQL requires
-- @no-transaction
create index concurrently idx_users_name on users (name);
