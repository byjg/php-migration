-- @description: Without the directive it runs in a transaction, and PostgreSQL rejects it
create index concurrently idx_users_createdate on users (createdate);
