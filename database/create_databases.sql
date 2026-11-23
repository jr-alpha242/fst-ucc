-- =====================================================================
-- FST-UCC — Création des bases de données
-- À exécuter une seule fois avant les migrations.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS app_metier
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE DATABASE IF NOT EXISTS app_evaluation
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
