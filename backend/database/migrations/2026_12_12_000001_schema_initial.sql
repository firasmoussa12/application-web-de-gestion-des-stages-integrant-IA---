-- ============================================================
--  000001 — Schéma initial (tables historiques de l'application)
--
--  Non destructif : CREATE TABLE IF NOT EXISTS uniquement.
--  Sur une base existante, cette migration ne modifie rien.
--  Sur une base neuve, elle crée les tables d'origine (sans données
--  fictives : les comptes se créent avec bin/creer-admin.php).
-- ============================================================

CREATE TABLE IF NOT EXISTS admins (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(100) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS filieres (
  id     INT AUTO_INCREMENT PRIMARY KEY,
  nom    VARCHAR(150) NOT NULL,
  niveau VARCHAR(50)  NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stagiaires (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  nom        VARCHAR(100) NOT NULL,
  prenom     VARCHAR(100) NOT NULL,
  filiere_id INT          NOT NULL,
  email      VARCHAR(100) NOT NULL UNIQUE,
  password   VARCHAR(255) NOT NULL,
  statut     ENUM('en_attente', 'accepte', 'refuse') NOT NULL DEFAULT 'en_attente',
  cv         VARCHAR(255) DEFAULT NULL,
  projet_zip VARCHAR(255) DEFAULT NULL,
  rapport    VARCHAR(255) DEFAULT NULL,
  CONSTRAINT fk_stagiaire_filiere FOREIGN KEY (filiere_id) REFERENCES filieres(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS encadreurs (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  nom          VARCHAR(100) NOT NULL,
  prenom       VARCHAR(100) NOT NULL,
  fonction     VARCHAR(150) NOT NULL,
  email        VARCHAR(150) NOT NULL,
  telephone    VARCHAR(30)  NOT NULL,
  stagiaire_id INT          NULL,
  CONSTRAINT fk_encadreur_stagiaire FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sujets (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  titre        VARCHAR(200) NOT NULL,
  description  TEXT         NOT NULL,
  filiere_id   INT          NULL,
  stagiaire_id INT          NULL,
  CONSTRAINT fk_sujet_filiere   FOREIGN KEY (filiere_id)   REFERENCES filieres(id)   ON DELETE SET NULL,
  CONSTRAINT fk_sujet_stagiaire FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT          NOT NULL,
  token      VARCHAR(255) NOT NULL UNIQUE,
  expires_at DATETIME     NOT NULL,
  created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_reset_stagiaire FOREIGN KEY (user_id) REFERENCES stagiaires(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  CONSTRAINT fk_analyse_stagiaire FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id) ON DELETE CASCADE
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
  CONSTRAINT fk_reco_analyse FOREIGN KEY (analyse_id) REFERENCES cv_analyses(id) ON DELETE CASCADE,
  CONSTRAINT fk_reco_sujet   FOREIGN KEY (sujet_id)   REFERENCES sujets(id)      ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS questions_securite (
  stagiaire_id   INT          NOT NULL PRIMARY KEY,
  question       VARCHAR(255) NOT NULL,
  reponse_hash   VARCHAR(255) NOT NULL,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_question_stagiaire FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bases très anciennes : colonnes des livrables (ex-migration_livrables.sql)
ALTER TABLE stagiaires
  ADD COLUMN IF NOT EXISTS projet_zip VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS rapport    VARCHAR(255) DEFAULT NULL;
