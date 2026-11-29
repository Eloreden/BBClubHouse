<?php
require_once __DIR__.'/team-domain.php';
function team_storage_ready(): bool { global $db; return (int)query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('team_state','team_history')")->fetchColumn()===2; }
function team_state_read(int $id): array { $json=query('SELECT state FROM team_state WHERE team_id=?',[$id])->fetchColumn();return $json?json_decode($json,true,512,JSON_THROW_ON_ERROR):new_team_state(); }
function team_can_manage(int $id,int $uid): bool { return (bool)query('SELECT 1 FROM entries e JOIN leagues l ON l.id=e.league_id WHERE e.team_id=? AND l.owner_id=? LIMIT 1',[$id,$uid])->fetchColumn(); }
