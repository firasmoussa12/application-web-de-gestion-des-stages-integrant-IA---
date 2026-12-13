-- ============================================================
--  000004 — Communication (messagerie, réunions, notifications)
--  et journalisation (historique des activités).
--  Les utilisateurs appartiennent à 3 tables (admins, encadreurs,
--  stagiaires) : un participant est identifié par (role, id).
--  L'intégrité de ces références polymorphes est garantie par la
--  couche Services (AccessControl) ; les suppressions de comptes
--  nettoient ces lignes (voir les contrôleurs de suppression).
-- ============================================================

CREATE TABLE IF NOT EXISTS messages (
  id                 BIGINT AUTO_INCREMENT PRIMARY KEY,
  expediteur_role    ENUM('admin', 'encadreur', 'stagiaire') NOT NULL,
  expediteur_id      INT          NOT NULL,
  destinataire_role  ENUM('admin', 'encadreur', 'stagiaire') NOT NULL,
  destinataire_id    INT          NOT NULL,
  contenu            TEXT         NOT NULL,
  piece_jointe       VARCHAR(255) NULL,
  piece_jointe_nom   VARCHAR(255) NULL,
  lu_le              DATETIME     NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_messages_destinataire (destinataire_role, destinataire_id, lu_le),
  INDEX idx_messages_expediteur (expediteur_role, expediteur_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reunions (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  encadreur_id    INT          NOT NULL,
  stagiaire_id    INT          NOT NULL,
  titre           VARCHAR(200) NOT NULL,
  ordre_du_jour   TEXT         NULL,
  debut           DATETIME     NOT NULL,
  duree_minutes   SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  lieu            VARCHAR(200) NULL,
  lien_visio      VARCHAR(500) NULL,
  statut          ENUM('planifiee', 'annulee', 'terminee') NOT NULL DEFAULT 'planifiee',
  motif_annulation VARCHAR(500) NULL,
  compte_rendu    TEXT         NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_reunions_encadreur (encadreur_id, debut),
  INDEX idx_reunions_stagiaire (stagiaire_id, debut),
  CONSTRAINT fk_reunion_encadreur FOREIGN KEY (encadreur_id) REFERENCES encadreurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_reunion_stagiaire FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id                BIGINT AUTO_INCREMENT PRIMARY KEY,
  destinataire_role ENUM('admin', 'encadreur', 'stagiaire') NOT NULL,
  destinataire_id   INT          NOT NULL,
  type              VARCHAR(40)  NOT NULL,
  titre             VARCHAR(200) NOT NULL,
  message           VARCHAR(500) NULL,
  lien              VARCHAR(255) NULL,
  lu_le             DATETIME     NULL,
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notifications_destinataire (destinataire_role, destinataire_id, lu_le, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal des actions importantes + fil d'activité des stagiaires
CREATE TABLE IF NOT EXISTS historique_activites (
  id            BIGINT AUTO_INCREMENT PRIMARY KEY,
  acteur_role   ENUM('admin', 'encadreur', 'stagiaire', 'systeme') NOT NULL,
  acteur_id     INT          NULL,
  acteur_nom    VARCHAR(200) NULL,
  action        VARCHAR(60)  NOT NULL,
  description   VARCHAR(500) NOT NULL,
  cible_type    VARCHAR(40)  NULL,
  cible_id      INT          NULL,
  stagiaire_id  INT          NULL,
  sensible      TINYINT(1)   NOT NULL DEFAULT 0,
  ip            VARCHAR(45)  NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_historique_stagiaire (stagiaire_id, id),
  INDEX idx_historique_acteur (acteur_role, acteur_id, id),
  INDEX idx_historique_action (action, created_at),
  CONSTRAINT fk_historique_stagiaire FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
