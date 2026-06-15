-- Rôles membre : éditeur (modification) ou lecteur (consultation + export)
-- Exécuter une fois sur la base projets.

SET NAMES utf8mb4;

ALTER TABLE project_members
  ADD COLUMN role ENUM('editor', 'viewer') NOT NULL DEFAULT 'editor' AFTER user_id;

ALTER TABLE project_invitations
  ADD COLUMN member_role ENUM('editor', 'viewer') NOT NULL DEFAULT 'editor' AFTER invitee_user_id;
