SET NAMES utf8mb4;

-- Supprime le stockage des mots de passe en clair (remplace l'ancienne migration ADD).
ALTER TABLE users
  DROP COLUMN admin_password_plain;
