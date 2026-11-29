<?php
/** A report, even in pre-match, may contain work that a reset must preserve. */
function calendar_has_activity(int $leagueId,bool $lock=false):bool {
    return (bool)query('SELECT m.id FROM matches m LEFT JOIN match_reports p ON p.match_id=m.id LEFT JOIN result_log r ON r.match_id=m.id WHERE m.league_id=? AND (m.home_score IS NOT NULL OR m.away_score IS NOT NULL OR p.match_id IS NOT NULL OR r.id IS NOT NULL) LIMIT 1'.($lock?' FOR UPDATE':''),[$leagueId])->fetch();
}
