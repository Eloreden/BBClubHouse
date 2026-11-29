<?php
declare(strict_types=1);

function new_league_code(): string {
    $alphabet='0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $code='';
    for($i=0;$i<6;$i++)$code.=$alphabet[random_int(0,35)];
    return $code;
}

function league_by_get(mixed $code,mixed $id,mixed $user): array|false {
    if(is_string($code)) {
        $code=strtoupper(trim($code));
        if(!preg_match('/^[A-Z0-9]{6}$/D',$code))return false;
        return query('SELECT l.*,u.name AS coach FROM leagues l JOIN users u ON u.id=l.owner_id WHERE l.share_code=?',[$code])->fetch();
    }
    if(!is_string($id) || !preg_match('/^[1-9][0-9]*$/D',$id))return false;
    $userId=$user['id']??0;
    return query('SELECT l.*,u.name AS coach FROM leagues l JOIN users u ON u.id=l.owner_id WHERE l.id=? AND (l.is_public=1 OR l.owner_id=? OR EXISTS (SELECT 1 FROM entries e WHERE e.league_id=l.id AND e.user_id=?))',[$id,$userId,$userId])->fetch();
}
