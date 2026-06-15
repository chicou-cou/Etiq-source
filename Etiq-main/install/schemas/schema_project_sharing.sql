-- Partage de projets : membres et invitations
-- Exécuter une fois sur la base truc_etique (projets).

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS project_members (
  project_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  role ENUM('editor', 'viewer') NOT NULL DEFAULT 'editor',
  joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (project_id, user_id),
  KEY idx_project_members_user (user_id),
  CONSTRAINT fk_project_members_project
    FOREIGN KEY (project_id) REFERENCES projects(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_invitations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id INT UNSIGNED NOT NULL,
  inviter_user_id INT UNSIGNED NOT NULL,
  invitee_user_id INT UNSIGNED NOT NULL,
  member_role ENUM('editor', 'viewer') NOT NULL DEFAULT 'editor',
  status ENUM('pending', 'accepted', 'declined') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  responded_at DATETIME NULL,
  KEY idx_invitations_invitee_status (invitee_user_id, status),
  KEY idx_invitations_project (project_id),
  KEY idx_invitations_project_invitee (project_id, invitee_user_id),
  CONSTRAINT fk_invitations_project
    FOREIGN KEY (project_id) REFERENCES projects(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
