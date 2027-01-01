-- @no-transaction

create table test2 (
  id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT
);

-- bad table name is intentional
DROP TABLE tests;
