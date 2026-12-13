-- ============================================================
--  migration_securite_ia.sql — À exécuter UNE fois sur une base
--  existante (phpMyAdmin > base gestion_stagiaires > Importer).
--
--  Migration ADDITIVE : aucune table ni colonne existante n'est
--  modifiée ou supprimée. Ajoute :
--   - rate_limits            : limitation des tentatives (connexion,
--                              inscription, réinitialisation, analyses de CV)
--   - cv_analyses            : profils issus de l'analyse des CV (CNN + compétences)
--   - recommandations_sujets : 5 sujets recommandés par analyse
--   - questions_securite     : question de sécurité (réponse hachée)
--
--  Ensuite, hachez les anciens mots de passe en clair :
--     php migrate_passwords.php
--  (sinon ils sont hachés automatiquement à la prochaine connexion)
-- ============================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS rate_limits (
  id         BIGINT AUTO_INCREMENT PRIMARY KEY,
  bucket     VARCHAR(40) NOT NULL,
  cle        CHAR(64)    NOT NULL,
  created_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_rate_limits (bucket, cle, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cv_analyses (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  stagiaire_id       INT          NOT NULL,
  cv_fichier         VARCHAR(255) NOT NULL,
  cv_hash            CHAR(64)     NOT NULL,
  modele             VARCHAR(80)  NOT NULL,
  source             ENUM('texte', 'pdf', 'cache') NOT NULL DEFAULT 'texte',
  profil_json        LONGTEXT     NOT NULL,
  synthese           TEXT         NULL,
  nb_sujets_analyses INT          NOT NULL DEFAULT 0,
  demandee_par       ENUM('admin', 'stagiaire') NOT NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_cv_analyses_stagiaire (stagiaire_id, id),
  INDEX idx_cv_analyses_hash (stagiaire_id, cv_hash),
  CONSTRAINT fk_analyse_stagiaire
    FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recommandations_sujets (
  id                     INT AUTO_INCREMENT PRIMARY KEY,
  analyse_id             INT          NOT NULL,
  sujet_id               INT          NULL,
  sujet_titre            VARCHAR(200) NOT NULL,
  rang                   TINYINT UNSIGNED NOT NULL,
  score                  TINYINT UNSIGNED NOT NULL,
  raison                 TEXT         NOT NULL,
  competences_communes   TEXT         NOT NULL,
  competences_manquantes TEXT         NOT NULL,
  exigences              TEXT         NOT NULL,
  INDEX idx_reco_analyse (analyse_id, rang),
  CONSTRAINT fk_reco_analyse
    FOREIGN KEY (analyse_id) REFERENCES cv_analyses(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_reco_sujet
    FOREIGN KEY (sujet_id) REFERENCES sujets(id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Question de sécurité de chaque stagiaire (récupération du mot de passe).
-- La réponse est stockée HACHÉE (password_hash), jamais en clair.
CREATE TABLE IF NOT EXISTS questions_securite (
  stagiaire_id   INT          NOT NULL PRIMARY KEY,
  question       VARCHAR(255) NOT NULL,
  reponse_hash   VARCHAR(255) NOT NULL,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_question_stagiaire
    FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
