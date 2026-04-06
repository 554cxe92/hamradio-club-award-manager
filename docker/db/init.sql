-- Runs once on first volume initialisation (docker-entrypoint-initdb.d).
-- Creates the test database and grants the app user full access to it.

CREATE DATABASE IF NOT EXISTS hb9vc_logbook_test
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

GRANT ALL PRIVILEGES ON hb9vc_logbook_test.* TO 'laravel'@'%';

FLUSH PRIVILEGES;
