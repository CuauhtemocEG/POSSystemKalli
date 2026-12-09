-- Hace opcional el correo de los usuarios (meseros, cocineros… suelen no tener).
-- El índice único se conserva: MySQL permite varios NULL en una columna UNIQUE.
-- Reversible con:  ALTER TABLE usuarios MODIFY email VARCHAR(100) NOT NULL;
--   (antes de revertir, asigne un correo a los usuarios que lo tengan en NULL)

ALTER TABLE usuarios MODIFY email VARCHAR(100) NULL;
