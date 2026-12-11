<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }
const ROOT = __DIR__.'/..';
ini_set('display_errors','0');
ini_set('log_errors','1');
ini_set('zend.exception_ignore_args','1');
require_once __DIR__.'/security.php';
if (!is_file(ROOT.'/config/local.php')) { throw new RuntimeException('Missing local configuration'); }
$config = require ROOT.'/config/local.php';
if (!in_array($config['environment'], ['dev','test','prod'], true)) throw new RuntimeException('Invalid environment');
if (!preg_match('~^(?:/[a-zA-Z0-9_-]+)*$~D', $config['base_url'])) throw new RuntimeException('Invalid base URL');
if ($config['environment']==='prod' && ($config['db_user']==='root' || $config['db_password']==='root')) throw new RuntimeException('Unsafe production database credentials');
ini_set('display_errors','0');
ini_set('log_errors','1');
date_default_timezone_set('Pacific/Auckland');
function db(): PDO { global $config; static $pdo; return $pdo ??= new PDO('mysql:host='.$config['db_host'].';port='.$config['db_port'].';dbname='.$config['db_name'].';charset=utf8mb4',$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]); }
function shop_db(): PDO { global $config; static $pdo; if($pdo)return $pdo; [$user,$password]=cgs_shop_credentials($config); return $pdo=new PDO('mysql:host='.$config['db_host'].';port='.$config['db_port'].';dbname='.$config['db_name'].';charset=utf8mb4',$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]); }
function e(mixed $x): string { return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function url(string $page='dashboard'): string { global $config; return $config['base_url'].'/index.php?page='.rawurlencode($page); }
function redirect(string $page): never { header('Location: '.url($page),true,303); exit; }
function audit(?int $id,string $event,?string $detail=null): void { $s=db()->prepare('INSERT INTO audit_events(user_id,event_type,details) VALUES (?,?,?)'); $s->execute([$id,$event,$detail]); }
function start_web(): void {
    global $config;
    $https=cgs_https();$prod=$config['environment']==='prod';
    cgs_security_headers($https,$prod);
    if($prod&&!$https){http_response_code(403);exit('HTTPS required.');}
    header("Content-Security-Policy: default-src 'self'; style-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
    if(!in_array($_SERVER['REQUEST_METHOD']??'', ['GET','HEAD','POST'],true)){header('Allow: GET, HEAD, POST');http_response_code(405);exit('Method not allowed.');}
    ini_set('session.use_strict_mode','1');ini_set('session.use_cookies','1');ini_set('session.use_only_cookies','1');ini_set('session.use_trans_sid','0');
    session_name('CGSSTAFFSESSID');
    session_set_cookie_params(['path'=>$config['base_url'].'/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
    if(!session_start())throw new RuntimeException('Unable to start staff session');
    $now=time();if(cgs_session_expired($_SESSION,$now)){$_SESSION=[];if(!session_regenerate_id(true))throw new RuntimeException('Unable to reset expired staff session');}
    $_SESSION['started']??=$now;$_SESSION['last']=$now;
}
function cgs_logout(): void {
    $_SESSION=[];$p=session_get_cookie_params();session_destroy();
    setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$p['path'],'domain'=>$p['domain'],'secure'=>$p['secure'],'httponly'=>$p['httponly'],'samesite'=>$p['samesite']]);
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function check_csrf(): void { if (!is_string($_POST['csrf']??null)||!hash_equals(csrf(),$_POST['csrf'])) {http_response_code(403);exit('Invalid or expired form. Return to the previous page and refresh.');} }
function current_user(): ?array { if(empty($_SESSION['uid'])) return null; $s=db()->prepare('SELECT id,name,email FROM users WHERE id=? AND active=1');$s->execute([$_SESSION['uid']]);$u=$s->fetch();if(!$u){unset($_SESSION['uid']);return null;} $s=db()->prepare('SELECT role_code FROM user_roles WHERE user_id=?');$s->execute([$u['id']]);$u['roles']=$s->fetchAll(PDO::FETCH_COLUMN);return $u; }
function allowed(array $u,array $roles): bool { return in_array('system_admin',$u['roles'],true)|| (bool)array_intersect($roles,$u['roles']); }
function login(string $email,string $password): bool {
    if(!cgs_login_input_valid($email,$password))return false;
    $email=strtolower(trim($email));
    $key=hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');
    $pdo=db();
    $s=$pdo->prepare('SELECT attempts FROM login_attempts WHERE attempt_key=? AND window_start >= NOW()-INTERVAL 15 MINUTE');
    $s->execute([$key]);
    if((int)$s->fetchColumn()>=20){audit(null,'login_rate_limited');return false;}
    $s=$pdo->prepare('SELECT * FROM users WHERE email=? AND active=1');
    $s->execute([$email]);$u=$s->fetch();
    $ok=password_verify($password,$u['password_hash']??'$2y$12$LQv3c1yqBWEsKn6gZtP1ueHjYzF3sK9oO2wZbAyQmBTehMvQXwL8O');
    if(!$u||!$ok){
        $s=$pdo->prepare('INSERT INTO login_attempts(attempt_key,attempts,window_start) VALUES (?,1,NOW()) ON DUPLICATE KEY UPDATE attempts=IF(window_start < NOW()-INTERVAL 15 MINUTE,1,attempts+1),window_start=IF(window_start < NOW()-INTERVAL 15 MINUTE,NOW(),window_start)');
        $s->execute([$key]);audit($u?(int)$u['id']:null,'login_failed');return false;
    }
    $pdo->prepare('DELETE FROM login_attempts WHERE attempt_key=?')->execute([$key]);
    if(!session_regenerate_id(true))throw new RuntimeException('Unable to renew staff session');$_SESSION=['uid'=>(int)$u['id'],'last'=>time(),'started'=>time()];
    $pdo->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$u['id']]);audit((int)$u['id'],'login');return true;
}
