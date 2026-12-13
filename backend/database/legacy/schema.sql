-- ============================================================
--  schema.sql — Base de données pour l'application Gestion Stagiaires
--  A importer dans phpMyAdmin (XAMPP) : onglet "Importer"
--  ou via la ligne de commande :
--     mysql -u root -p < schema.sql
--
--  Ce schéma correspond exactement à ce qu'attend le backend PHP
--  (auth.php, stagiaires.php, upload_cv.php, demande_reset.php,
--  reset_password.php, encadreurs.php, filieres.php, sujets.php,
--  recommandation.php, analyses.php).
--
--  Base EXISTANTE : n'importez pas ce fichier, importez seulement
--  migration_securite_ia.sql (ajout des nouvelles tables).
--
--  Les mots de passe des comptes de test sont hachés (bcrypt).
-- ============================================================

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS gestion_stagiaires
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE gestion_stagiaires;

-- ------------------------------------------------------------
-- Table : admins (compte(s) administrateur)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(100) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Compte de test : admin / admin123 (à changer : php creer_admin.php)
INSERT IGNORE INTO admins (username, password) VALUES
  ('admin', '$2y$10$gyQnFnbzx3lz34b2VwH5xuGS.5S3ZJsdZzRtWxQV8QshDx7DmhXl.');

-- ------------------------------------------------------------
-- Table : filieres
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS filieres (
  id     INT AUTO_INCREMENT PRIMARY KEY,
  nom    VARCHAR(150) NOT NULL,
  niveau VARCHAR(50)  NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Données de démonstration (INSERT IGNORE : réimporter le fichier ne crée pas de doublons)
INSERT IGNORE INTO filieres (id, nom, niveau) VALUES
  (1, 'Génie Informatique', '2ème année'),
  (2, 'Réseaux et Systèmes', '1ère année'),
  (3, 'Intelligence Artificielle', 'Master 2'),
  (4, 'Licence', '3ème année');

-- ------------------------------------------------------------
-- Table : stagiaires
-- L'identifiant de connexion d'un stagiaire est son adresse email.
-- Le champ "cv" contient le chemin relatif du fichier téléversé
-- (ex : "uploads/cv_3_1699999999_ab12cd34.pdf"), rempli par
-- upload_cv.php, et NULL tant qu'aucun CV n'a été déposé.
-- ------------------------------------------------------------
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
  CONSTRAINT fk_stagiaire_filiere
    FOREIGN KEY (filiere_id) REFERENCES filieres(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO stagiaires (id, nom, prenom, filiere_id, email, password, statut) VALUES
  (1, 'Ben Ali', 'Sami', 1, 'sami.benali@example.com', '$2y$10$Bp8Dta46UxPZl0VVEfuQ2.Dkl.Q3omhzvbI.2Y1MzOTuXvuRu4niC', 'accepte'),
  (2, 'Trabelsi', 'Nour', 2, 'nour.trabelsi@example.com', '$2y$10$jHDaYvqj/dQtfzmlbnxShe2zmaLNs759kmI3QFezrLwT3MSr5r0UK', 'en_attente');

-- ------------------------------------------------------------
-- Table : encadreurs
-- stagiaire_id = NULL  ->  encadreur disponible dans le pool
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS encadreurs (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  nom          VARCHAR(100) NOT NULL,
  prenom       VARCHAR(100) NOT NULL,
  fonction     VARCHAR(150) NOT NULL,
  email        VARCHAR(150) NOT NULL,
  telephone    VARCHAR(30)  NOT NULL,
  stagiaire_id INT          NULL,
  CONSTRAINT fk_encadreur_stagiaire
    FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO encadreurs (id, nom, prenom, fonction, email, telephone, stagiaire_id) VALUES
  (1, 'Khelifi', 'Amine', 'Ingénieur logiciel senior', 'amine.khelifi@example.com', '20111222', 1),
  (2, 'Gharbi', 'Salma', 'Chef de projet', 'salma.gharbi@example.com', '20333444', NULL);

-- ------------------------------------------------------------
-- Table : sujets
-- filiere_id = NULL   -> sujet ouvert à toutes les filières
-- stagiaire_id = NULL -> sujet disponible dans le pool
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sujets (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  titre        VARCHAR(200) NOT NULL,
  description  TEXT         NOT NULL,
  filiere_id   INT          NULL,
  stagiaire_id INT          NULL,
  CONSTRAINT fk_sujet_filiere
    FOREIGN KEY (filiere_id) REFERENCES filieres(id)
    ON DELETE SET NULL,
  CONSTRAINT fk_sujet_stagiaire
    FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO sujets (id, titre, description, filiere_id, stagiaire_id) VALUES
  (1, 'Application de gestion des stagiaires', 'Développement d''une application web avec Angular et PHP/MySQL.', 1, 1),
  (2, 'Mise en place d''un réseau sécurisé', 'Conception et déploiement d''une infrastructure réseau sécurisée.', 2, NULL);

-- ------------------------------------------------------------
-- Table : password_reset_tokens
-- Utilisée par demande_reset.php / reset_password.php pour le
-- parcours "Mot de passe oublié" (lien envoyé par email, valable
-- 1 heure, à usage unique). La colonne token contient l'empreinte
-- SHA-256 du jeton, jamais le jeton lui-même.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT          NOT NULL,
  token      VARCHAR(255) NOT NULL UNIQUE,
  expires_at DATETIME     NOT NULL,
  created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_reset_stagiaire
    FOREIGN KEY (user_id) REFERENCES stagiaires(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Sécurité et analyse des CV (modèle CNN) — identiques à migration_securite_ia.sql
-- ------------------------------------------------------------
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
