---
sidebar_position: 1
title: Getting Started
description: Get started with PHP Database Migration - a framework-agnostic database versioning tool using pure SQL
---

# Getting Started with PHP Database Migration

## Why Pure SQL Commands?

Most frameworks use programming statements for database versioning instead of pure SQL. While framework-specific approaches have advantages like:

* Framework commands for complex tasks
* Database-agnostic code
* Built-in framework integration

However, in real-world projects, developers often use tools like MySQL Workbench or DataGrip to make database changes and then spend time translating SQL to framework code. This library embraces SQL-first approach, allowing you to use your database tools' native SQL output directly.

## Installation

```bash
composer require "byjg/migration"
```

The package includes both the library and a built-in CLI tool (no additional packages needed).

:::tip
The CLI is automatically available at `vendor/bin/migrate`. See the [CLI documentation](cli-usage.md) for detailed commands and options.
:::

## Basic Usage

1. Create your migration directory structure:
```text
<root dir>
    |
    +-- base.sql           # Initial database schema
    |
    +-- /migrations
            |
            +-- /up        # Scripts to upgrade version
            |    |
            |    +-- 00001.sql
            |    +-- 00002.sql
            |
            +-- /down      # Scripts to downgrade version (optional)
                 |
                 +-- 00001.sql
                 +-- 00000.sql
```

2. Initialize in your code:

```php
<?php
// Create database connection
$connectionUri = new \ByJG\Util\Uri('mysql://user:pass@localhost/database');

// Register database handler
\ByJG\DbMigration\Migration::registerDatabase(\ByJG\DbMigration\Database\MySqlDatabase::class);

// Create migration instance
$migration = new \ByJG\DbMigration\Migration($connectionUri, '/path/to/migrations');

// Optional: Add progress callback
$migration->addCallbackProgress(function ($action, $currentVersion, $fileInfo) {
    echo "$action, $currentVersion, {$fileInfo['description']}\n";
});

// First run only, pick ONE (see "First run" below):
$migration->reset();             // new database: runs base.sql (drops the database first!)
// $migration->createVersion();  // existing database: only starts tracking, base.sql is NOT run

// Run migrations
$migration->update();
```

## First run: new database vs existing database

The first command depends on whether the database already exists:

- **Existing database:** `base.sql` is just a dump of the schema that is already in the database, kept so a
  new environment can be built from scratch. Running it again would recreate what is already there, so
  `create` / `install` never runs it: it only starts tracking versions from 0.
- **New, empty database:** nothing is there yet, so `base.sql` has to be executed. That is what `reset` is
  for: it erases everything and builds the database from `base.sql`.

| Situation | First command | What it does |
|-----------|---------------|--------------|
| **New database** (empty, or one you can throw away) | `reset` / `$migration->reset()` | Drops and recreates the database, creates the version table, runs `base.sql`, sets version 0 as `complete`, then runs all migrations |
| **Existing database** (`base.sql` is a dump of it) | `create` / `install` / `$migration->createVersion()` | Only creates the version table with version 0 as `unknown`. `base.sql` is **not** executed |

After the first run, use `update` (or `up` / `down`) to apply new migrations. `update` and `up` start
from the version after the current one, so they never execute `base.sql`.

:::danger
`reset` drops the database. Use it only on a new database or one whose data you can lose, never as a routine
command in production.
:::

## CLI Usage

Alternatively, you can use the built-in command-line tool:

```bash
# First run on a NEW database: runs base.sql and all migrations (drops the database first!)
vendor/bin/migrate reset \
  --connection mysql://user:pass@localhost/database \
  --path /path/to/migrations

# OR first run on an EXISTING database: only creates the version table (base.sql is not run)
vendor/bin/migrate create \
  --connection mysql://user:pass@localhost/database \
  --path /path/to/migrations

# Run migrations to latest version
vendor/bin/migrate update \
  --connection mysql://user:pass@localhost/database \
  --path /path/to/migrations

# Check current version
vendor/bin/migrate version \
  --connection mysql://user:pass@localhost/database
```

For complete CLI documentation, see [CLI Usage](cli-usage.md).

## Next Steps

- Learn about [Migration Scripts](migration-scripts.md)
- See [Database-specific setup](database-setup.md)
- Explore the [API Reference](api-reference.md)
- Check [CLI Usage](cli-usage.md) 