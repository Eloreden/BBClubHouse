-- Un solo ALTER: eventuali nickname equivalenti interrompono la migrazione.
-- Conserva nomi, email esistenti, password e collegamenti agli account.
ALTER TABLE users
 MODIFY email VARCHAR(190) NULL,
 ADD COLUMN name_key VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
   GENERATED ALWAYS AS (LOWER(TRIM(name))) STORED,
 ADD UNIQUE KEY users_nickname_unique (name_key);
