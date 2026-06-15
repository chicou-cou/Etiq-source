SET NAMES utf8mb4;

ALTER TABLE users
  CHANGE COLUMN email username VARCHAR(80) NOT NULL;

ALTER TABLE users
  DROP INDEX users_email_unique,
  ADD UNIQUE KEY users_username_unique (username);
