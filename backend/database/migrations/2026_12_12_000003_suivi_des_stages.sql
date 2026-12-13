-- ============================================================
--  000003 — Suivi des stages : sujets enrichis, étapes, tâches,
--  livrables versionnés, évaluations.
--  Non destructif : ajout de colonnes / tables, reprise des
--  livrables déjà déposés (version 1), aucune suppression.
-- ============================================================

-- ---------- Sujets : objectifs, compétences, propositions des encadreurs ----------
ALTER TABLE sujets
  ADD COLUMN IF NOT EXISTS objectifs             TEXT NULL AFTER description,
  ADD COLUMN IF NOT EXISTS competences_requises  TEXT NULL AFTER objectifs,
  ADD COLUMN IF NOT EXISTS recommandations       TEXT NULL AFTER competences_requises,
  ADD COLUMN IF NOT EXISTS statut_validation     ENUM('approuve', 'propose', 'refuse') NOT NULL DEFAULT 'approuve',
  ADD COLUMN IF NOT EXISTS propose_par           INT  NULL COMMENT 'encadreurs.id (sujet proposé)',
  ADD COLUMN IF NOT EXISTS motif_refus           VARCHAR(500) NULL,
  ADD COLUMN IF NOT EXISTS created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD COLUMN IF NOT EXISTS updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE sujets ADD INDEX IF NOT EXISTS idx_sujets_validation (statut_validation, stagiaire_id);
ALTER TABLE sujets ADD CONSTRAINT fk_sujet_propose_par FOREIGN KEY IF NOT EXISTS (propose_par) REFERENCES encadreurs(id) ON DELETE SET NULL;

-- Étapes de réalisation d'un sujet (définies par l'encadreur)
CREATE TABLE IF NOT EXISTS sujet_etapes (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  sujet_id    INT          NOT NULL,
  ordre       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  titre       VARCHAR(200) NOT NULL,
  description TEXT         NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_etapes_sujet (sujet_id, ordre),
  CONSTRAINT fk_etape_sujet FOREIGN KEY (sujet_id) REFERENCES sujets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Tâches ----------
CREATE TABLE IF NOT EXISTS taches (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  stagiaire_id     INT          NOT NULL,
  encadreur_id     INT          NULL COMMENT 'auteur de la tâche',
  etape_id         INT          NULL,
  titre            VARCHAR(200) NOT NULL,
  description      TEXT         NULL,
  objectifs        TEXT         NULL,
  date_limite      DATE         NULL,
  priorite         ENUM('basse', 'moyenne', 'haute', 'critique') NOT NULL DEFAULT 'moyenne',
  statut           ENUM('a_faire', 'en_cours', 'en_attente_validation', 'a_corriger', 'terminee') NOT NULL DEFAULT 'a_faire',
  date_soumission  DATETIME     NULL,
  date_validation  DATETIME     NULL,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_taches_stagiaire (stagiaire_id, statut),
  INDEX idx_taches_echeance (date_limite, statut),
  CONSTRAINT fk_tache_stagiaire FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id)   ON DELETE CASCADE,
  CONSTRAINT fk_tache_encadreur FOREIGN KEY (encadreur_id) REFERENCES encadreurs(id)   ON DELETE SET NULL,
  CONSTRAINT fk_tache_etape     FOREIGN KEY (etape_id)     REFERENCES sujet_etapes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tache_commentaires (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  tache_id    INT          NOT NULL,
  auteur_role ENUM('admin', 'encadreur', 'stagiaire') NOT NULL,
  auteur_id   INT          NOT NULL,
  type        ENUM('commentaire', 'soumission', 'validation', 'correction') NOT NULL DEFAULT 'commentaire',
  contenu     TEXT         NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_commentaires_tache (tache_id, id),
  CONSTRAINT fk_commentaire_tache FOREIGN KEY (tache_id) REFERENCES taches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Livrables versionnés ----------
-- stagiaires.rapport / stagiaires.projet_zip restent renseignés avec la
-- DERNIÈRE version (compatibilité), l'historique complet est ici.
CREATE TABLE IF NOT EXISTS livrables (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  stagiaire_id     INT          NOT NULL,
  type             ENUM('rapport', 'projet') NOT NULL,
  version          SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  fichier          VARCHAR(255) NOT NULL,
  nom_original     VARCHAR(255) NULL,
  taille           INT UNSIGNED NULL,
  commentaire      TEXT         NULL COMMENT 'note du stagiaire au dépôt',
  statut           ENUM('depose', 'valide', 'refuse', 'modifications_demandees') NOT NULL DEFAULT 'depose',
  observations     TEXT         NULL,
  justification    TEXT         NULL,
  traite_par       INT          NULL COMMENT 'encadreurs.id',
  traite_le        DATETIME     NULL,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_livrable_version (stagiaire_id, type, version),
  INDEX idx_livrables_statut (statut),
  CONSTRAINT fk_livrable_stagiaire FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id) ON DELETE CASCADE,
  CONSTRAINT fk_livrable_encadreur FOREIGN KEY (traite_par)   REFERENCES encadreurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reprise des livrables déjà déposés (version 1, statut « déposé »)
INSERT INTO livrables (stagiaire_id, type, version, fichier, nom_original)
SELECT s.id, 'rapport', 1, s.rapport, NULL FROM stagiaires s
WHERE s.rapport IS NOT NULL AND s.rapport <> ''
  AND NOT EXISTS (SELECT 1 FROM livrables l WHERE l.stagiaire_id = s.id AND l.type = 'rapport');

INSERT INTO livrables (stagiaire_id, type, version, fichier, nom_original)
SELECT s.id, 'projet', 1, s.projet_zip, NULL FROM stagiaires s
WHERE s.projet_zip IS NOT NULL AND s.projet_zip <> ''
  AND NOT EXISTS (SELECT 1 FROM livrables l WHERE l.stagiaire_id = s.id AND l.type = 'projet');

-- ---------- Évaluations ----------
-- 8 critères notés sur 20 ; note_globale = moyenne calculée par le serveur.
CREATE TABLE IF NOT EXISTS evaluations (
  id                      INT AUTO_INCREMENT PRIMARY KEY,
  stagiaire_id            INT          NOT NULL,
  encadreur_id            INT          NULL,
  type                    ENUM('intermediaire', 'finale') NOT NULL DEFAULT 'intermediaire',
  qualite_technique       DECIMAL(4,2) NOT NULL,
  respect_delais          DECIMAL(4,2) NOT NULL,
  autonomie               DECIMAL(4,2) NOT NULL,
  communication           DECIMAL(4,2) NOT NULL,
  assiduite               DECIMAL(4,2) NOT NULL,
  qualite_rapport         DECIMAL(4,2) NOT NULL,
  qualite_projet          DECIMAL(4,2) NOT NULL,
  atteinte_objectifs      DECIMAL(4,2) NOT NULL,
  note_globale            DECIMAL(4,2) NOT NULL,
  appreciation            TEXT         NOT NULL,
  recommandations         TEXT         NULL,
  publiee                 TINYINT(1)   NOT NULL DEFAULT 0,
  publiee_le              DATETIME     NULL,
  created_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_evaluations_stagiaire (stagiaire_id, created_at),
  CONSTRAINT chk_eval_note CHECK (note_globale BETWEEN 0 AND 20),
  CONSTRAINT fk_evaluation_stagiaire FOREIGN KEY (stagiaire_id) REFERENCES stagiaires(id) ON DELETE CASCADE,
  CONSTRAINT fk_evaluation_encadreur FOREIGN KEY (encadreur_id) REFERENCES encadreurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
