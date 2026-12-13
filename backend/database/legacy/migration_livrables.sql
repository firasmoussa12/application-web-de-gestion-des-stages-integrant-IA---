-- À exécuter UNE fois dans phpMyAdmin (base existante) :
ALTER TABLE stagiaires
  ADD COLUMN projet_zip VARCHAR(255) DEFAULT NULL,
  ADD COLUMN rapport    VARCHAR(255) DEFAULT NULL;
