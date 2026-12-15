-- Creates the account the portal runs with: SELECT, INSERT, UPDATE and DELETE on the portal database, nothing else.
-- It cannot CREATE, ALTER, DROP or TRUNCATE a table, so a bug that reaches the connection cannot change the schema.
-- Migrations keep the full-rights account the mysql image made (DB_MIGRATE_USERNAME). Setup: docker/README.md.
--
-- Run it as root, connected to the portal database, with @app_user and @app_password set first (the docker/README.md
-- command does this inside the mysql container):
--
--   mysql -u root -p --init-command="SET @app_user='portal_app', @app_password='...'" portal_database < create-app-user.sql
--
-- CREATE USER fails when the account exists. Granting DML to the existing full-rights account would look like success
-- while it kept every privilege, so the script refuses instead. To change the password later:
-- ALTER USER 'portal_app'@'%' IDENTIFIED BY '...';

-- Both statements are prepared before either runs. An unset variable or a missing database makes one of them invalid
-- (QUOTE turns NULL into the bare word NULL, CONCAT with NULL gives NULL), so the script stops before creating anything.
SET @app_account = CONCAT(QUOTE(@app_user), '@''%''');
SET @app_create = CONCAT('CREATE USER ', @app_account, ' IDENTIFIED BY ', QUOTE(@app_password));
SET @app_grant = CONCAT('GRANT SELECT, INSERT, UPDATE, DELETE ON `', REPLACE(DATABASE(), '`', '``'), '`.* TO ', @app_account);
PREPARE app_create FROM @app_create;
PREPARE app_grant FROM @app_grant;

EXECUTE app_create;
EXECUTE app_grant;

DEALLOCATE PREPARE app_create;
DEALLOCATE PREPARE app_grant;
SET @app_password = NULL, @app_create = NULL;
