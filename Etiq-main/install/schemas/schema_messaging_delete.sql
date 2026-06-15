-- Suppression côté utilisateur (les logs restent visibles en admin)
-- Exécuter sur la base truc_etique si la messagerie existe déjà.

SET NAMES utf8mb4;

ALTER TABLE chat_messages
  ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL AFTER created_at;

CREATE TABLE IF NOT EXISTS chat_conversation_hidden (
  user_id INT UNSIGNED NOT NULL,
  conversation_id INT UNSIGNED NOT NULL,
  hidden_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, conversation_id),
  KEY idx_conv_hidden_conv (conversation_id),
  CONSTRAINT fk_conv_hidden_conv
    FOREIGN KEY (conversation_id) REFERENCES chat_conversations(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
