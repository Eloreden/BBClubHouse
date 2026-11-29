-- Apply manually after a backup. Existing leagues remain public.
ALTER TABLE leagues
 ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 1,
 ADD COLUMN share_code CHAR(6) CHARACTER SET ascii COLLATE ascii_bin NULL,
 ADD UNIQUE KEY league_share_code_unique (share_code);

DELIMITER //
CREATE PROCEDURE backfill_league_codes()
BEGIN
 DECLARE league_to_update INT UNSIGNED;
 DECLARE candidate CHAR(6);
 WHILE EXISTS (SELECT 1 FROM leagues WHERE share_code IS NULL) DO
  SELECT id INTO league_to_update FROM leagues WHERE share_code IS NULL ORDER BY id LIMIT 1;
  REPEAT
   SET candidate = UPPER(LPAD(CONV(CAST(CONV(HEX(RANDOM_BYTES(4)),16,10) AS UNSIGNED) % 2176782336,10,36),6,'0'));
  UNTIL NOT EXISTS (SELECT 1 FROM leagues WHERE share_code=candidate) END REPEAT;
  UPDATE leagues SET share_code=candidate WHERE id=league_to_update;
 END WHILE;
END//
DELIMITER ;
CALL backfill_league_codes();
DROP PROCEDURE backfill_league_codes;

ALTER TABLE leagues MODIFY COLUMN share_code CHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;
