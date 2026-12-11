<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/security.php';
$n=0;function check_sec(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException($name);$n++;}
check_sec(cgs_session_expired(['last'=>100,'started'=>100],3700),'idle expiration');
check_sec(!cgs_session_expired(['last'=>101,'started'=>100],3700),'idle valid');
check_sec(cgs_session_expired(['last'=>43200,'started'=>0],43200),'absolute timeout');
check_sec(cgs_session_expired(['last'=>500],100),'future timestamp');
check_sec(cgs_session_expired(['last'=>'100'],100),'invalid timestamp');
check_sec(cgs_login_input_valid('staff@example.com','password123'),'valid credentials');
check_sec(!cgs_login_input_valid(['staff@example.com'],'password123'),'array email');
check_sec(!cgs_login_input_valid('staff@example.com',['x']),'array password');
check_sec(!cgs_login_input_valid('staff@example.com',str_repeat('a',73)),'password limit');
check_sec(!cgs_login_input_valid('staff@example.com',"x\0"),'null byte');
check_sec(cgs_shop_query_valid(['q'=>'solid flags','category'=>'1','p'=>'2']),'normal query');
check_sec(!cgs_shop_query_valid(['q'=>['x']]),'array query');
check_sec(!cgs_shop_query_valid(['q'=>str_repeat('a',241)]),'long query');
check_sec(!cgs_shop_query_valid(['q'=>str_repeat('a ',13)]),'too many words');
check_sec(!cgs_shop_query_valid(['q'=>"a\0"]),'control byte');
check_sec(!cgs_shop_query_valid(['q'=>"\xff"]),'invalid UTF8');
check_sec(cgs_shop_query_valid(['q'=>'Māori flags']),'unicode');
$c=['environment'=>'test','db_user'=>'root','db_password'=>'root'];
check_sec(cgs_shop_credentials($c)===['root','root'],'local compatibility');
$c['environment']='prod';try{cgs_shop_credentials($c);$failed=false;}catch(RuntimeException){$failed=true;}check_sec($failed,'production denies shared credentials');
$c['shop_db_user']='root';$c['shop_db_password']='secret';try{cgs_shop_credentials($c);$failed=false;}catch(RuntimeException){$failed=true;}check_sec($failed,'root forbidden');
$c['shop_db_user']='shop_reader';check_sec(cgs_shop_credentials($c)===['shop_reader','secret'],'dedicated credentials');
$c['shop_db_password']='';try{cgs_shop_credentials($c);$failed=false;}catch(RuntimeException){$failed=true;}check_sec($failed,'empty password denied');
$_SERVER['HTTPS']='off';check_sec(!cgs_https(),'HTTP');$_SERVER['HTTPS']='on';check_sec(cgs_https(),'HTTPS');
echo "$n security foundation checks passed. No database writes performed.\n";
