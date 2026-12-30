-- @description: Outside a transaction, as PostgreSQL requires
-- @transaction: false
create index concurrently idx_users_name on users (name);
