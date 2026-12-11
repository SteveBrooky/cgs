<?php
declare(strict_types=1);
// Shared, side-effect-free security helpers. No customer authentication yet.
function cgs_https(): bool { return in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true); }
function cgs_security_headers(bool $https,bool $production): void {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Cache-Control: no-store');
    if($https&&$production)header('Strict-Transport-Security: max-age=31536000');
}
function cgs_session_expired(array $session,int $now): bool {
    foreach(['last','started'] as $key)if(isset($session[$key])&&(!is_int($session[$key])||$session[$key]>$now))return true;
    return (isset($session['last'])&&$now-$session['last']>=3600)||(isset($session['started'])&&$now-$session['started']>=43200);
}
function cgs_login_input_valid(mixed $email,mixed $password): bool {
    return is_string($email)&&is_string($password)&&strlen($email)<=254&&strlen($password)<=72&&$password!==''&&!str_contains($password,"\0")&&filter_var(trim($email),FILTER_VALIDATE_EMAIL)!==false;
}
function cgs_shop_credentials(array $config): array {
    $dedicated=array_key_exists('shop_db_user',$config)||array_key_exists('shop_db_password',$config);
    if(!$dedicated&&$config['environment']!=='prod')return [$config['db_user'],$config['db_password']];
    $u=$config['shop_db_user']??null;$p=$config['shop_db_password']??null;
    if(!is_string($u)||!is_string($p)||trim($u)===''||$p===''||strcasecmp($u,'root')===0||strcasecmp($u,(string)$config['db_user'])===0)throw new RuntimeException('Separate shop database credentials required');
    return [$u,$p];
}
function cgs_shop_query_valid(array $get): bool {
    foreach(['q'=>240,'page'=>40,'category'=>16,'p'=>6,'image'=>10,'id'=>10,'variant'=>10,'qty'=>4,'kind'=>10,'flow'=>16,'address'=>18] as $key=>$max){
        if(!array_key_exists($key,$get))continue;
        $v=$get[$key];if(!is_string($v)||strlen($v)>$max||preg_match('//u',$v)!==1||preg_match('/[\x00-\x1f\x7f]/',$v))return false;
        if($key==='q'&&count(preg_split('/\s+/u',trim($v),-1,PREG_SPLIT_NO_EMPTY))>12)return false;
    }
    return true;
}
