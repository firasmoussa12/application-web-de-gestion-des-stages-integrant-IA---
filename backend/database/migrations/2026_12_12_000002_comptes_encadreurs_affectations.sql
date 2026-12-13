-- ============================================================
--  000002 — Comptes encadreurs et table d'affectation
--
--  Problème corrigé : encadreurs.stagiaire_id ne permettait qu'UN
--  stagiaire par encadreur et ne gardait aucun historique.
--  -> table affectations (N stagiaires par encadreur, historique
--     daté, une seule affectation active par couple).
--
--  Non destructif :
--   - les affectations existantes sont COPIÉES dans affectations ;
--   - la colonne encadreurs.stagiaire_id est CONSERVÉE (obsolète,
--     plus lue par l'application) ;
--   - aucune donnée n'est supprimée.
-- ============================================================

-- ---------- Encadreurs : authentification, profil, permissions ----------
-- L'email devient l'identifiant de connexion : vide -> NULL avant l'index unique
ALTER TABLE encadreurs MODIFY email VARCHAR(150) NULL;
ALTER TABLE encadreurs MODIFY telephone VARCHAR(30) NULL;
UPDATE encadreurs SET email = NULL WHERE email = '';
UPDATE encadreurs SET email = LOWER(TRIM(email)) WHERE email IS NOT NULL;

ALTER TABLE encadreurs
  ADD COLUMN IF NOT EXISTS password                VARCHAR(255) NULL AFTER telephone,
  ADD COLUMN IF NOT EXISTS actif                   TINYINT(1)   NOT NULL DEFAULT 0 AFTER password,
  ADD COLUMN IF NOT EXISTS specialite              VARCHAR(150) NULL AFTER fonction,
  ADD COLUMN IF NOT EXISTS bureau                  VARCHAR(150) NULL AFTER telephone,
  ADD COLUMN IF NOT EXISTS capacite_max            TINYINT UNSIGNED NOT NULL DEFAULT 6,
  ADD COLUMN IF NOT EXISTS peut_voir_analyses      TINYINT(1)   NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS peut_proposer_sujets    TINYINT(1)   NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS derniere_connexion      DATETIME     NULL,
  ADD COLUMN IF NOT EXISTS created_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD COLUMN IF NOT EXISTS updated_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE encadreurs ADD UNIQUE INDEX IF NOT EXISTS uq_encadreurs_email (email);
ALTER TABLE encadreurs MODIFY stagiaire_id INT NULL COMMENT 'OBSOLETE depuis 2026-12 : remplacé par la table affectations (conservé pour l''historique)';

-- Jetons à usage unique des encadreurs (activation du compte, réinitialisation)
-- Seule l'empreinte SHA-256 est stockée.
CREATE TABLE IF NOT EXISTS jetons_encadreurs (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  encadreur_id INT          NOT NULL,
  type         ENUM('activation', 'reinitialisation') NOT NULL,
  token_hash   CHAR(64)     NOT NULL,
  expires_at   DATETIME     NOT NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_jetons_encadreurs_hash (token_hash),
  INDEX idx_jetons_encadreur (encadreur_id, type),
  CONSTRAINT fk_jeton_encadreur FOREIGN KEY (encadreur_id) REFERENCES encadreurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Question de sécurité des encadreurs (réponse hachée)
CREATE TABLE IF NOT EXISTS questions_securite_encadreurs (
  encadreur_id INT          NOT NULL PRIMARY KEY,
  question     VARCHAR(255) NOT NULL,
  reponse_hash VARCHAR(255) NOT NULL,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_question_encadreur FOREIGN KEY (encadreur_id) REFERENCES encadreurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Stagiaires : informations du stage ----------
ALTER TABLE stagiaires
  ADD COLUMN IF NOT EXISTS telephone        VARCHAR(30)  NULL AFTER email,
  ADD COLUMN IF NOT EXISTS date_debut_stage DATE         NULL,
  ADD COLUMN IF NOT EXISTS date_fin_stage   DATE         NULL,
  ADD COLUMN IF NOT EXISTS statut_stage     ENUM('non_demarre', 'en_cours', 'termine', 'suspendu') NOT NULL DEFAULT 'non_demarre',
  ADD COLUMN IF NOT EXISTS derniere_activite DATETIME    NULL,
  ADD COLUMN IF NOT EXISTS created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD COLUMN IF NOT EXISTS updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE stagiaires ADD INDEX IF NOT EXISTS idx_stagiaires_statut (statut, statut_stage);

-- ---------- Affectations encadreur <-> stagiaire (N:N, historisée) ----------
-- Cardinalités : un encadreur suit 0..N stagiaires ; un stagiaire a 0..N encadreurs.
-- date_fin NULL = affectation active. La colonne générée actif_cle
-- (1 si active, NULL sinon) garantit une seule affectation ACTIVE par couple
-- tout en conservant l'historique des affectations terminées.
CREATE TABLE IF NOT EXISTS affectations (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  stagiaire_id   INT          NOT NULL,
  encadreur_id   INT          NOT NULL,
  date_debut     DATE         NOT NULL,
  date_fin       DATE         NULL,
  motif_fin      VARCHAR(255) NULL,
  affecte_par    INT          NULL COMMENT 'admins.id',
  actif_cle      TINYINT GENERATED ALWAYS AS (IF(date_fin IS NULL, 1, NULL)) STORED,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_affectation_active (stagiaire_id, encadreur_id, actif_cle),
  INDEX idx_affectations_encadreur (encadreur_id, date_fin),
  INDEX idx_affectations_stagiaire (stagiaire_id, date_fin),
  CONSTRAINT fk_affectation_stagiaire FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id) ON DELETE CASCADE,
  CONSTRAINT fk_affectation_encadreur FOREIGN KEY (encadreur_id) REFERENCES encadreurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_affectation_admin     FOREIGN KEY (affecte_par)  REFERENCES admins(id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reprise des affectations existantes (idempotente)
INSERT INTO affectations (stagiaire_id, encadreur_id, date_debut)
SELECT e.stagiaire_id, e.id, CURDATE()
FROM encadreurs e
WHERE e.stagiaire_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM affectations a
    WHERE a.stagiaire_id = e.stagiaire_id AND a.encadreur_id = e.id AND a.date_fin IS NULL
  );

-- Un stagiaire accepté qui a déjà un sujet ou un encadreur est considéré « en cours »
UPDATE stagiaires s
SET s.statut_stage = 'en_cours'
WHERE s.statut = 'accepte' AND s.statut_stage = 'non_demarre'
  AND (EXISTS (SELECT 1 FROM affectations a WHERE a.stagiaire_id = s.id AND a.date_fin IS NULL)
       OR EXISTS (SELECT 1 FROM sujets sj WHERE sj.stagiaire_id = s.id));
