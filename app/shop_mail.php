<?php
declare(strict_types=1);
// No implicit live delivery. Environment comes from protected local.php and must match Apache.
function sm_env(string $key): string { foreach ([getenv($key), $_SERVER[$key]??null, $_ENV[$key]??null, $_SERVER['REDIRECT_'.$key]??null, getenv('REDIRECT_'.$key)] as $v) {if(is_string($v)&&trim($v)!=='')return trim($v);}return '';  }
function sm_settings(array $cfg): array {
 $env=$cfg['environment']??'';$declared=sm_env('CGS_ENVIRONMENT');$mode=sm_env('CGS_EMAIL_MODE');$override=sm_env('CGS_EMAIL_OVERRIDE');
 $transport=sm_env('CGS_EMAIL_TRANSPORT')?:'mail';$origin=rtrim(sm_env('CGS_PUBLIC_ORIGIN'),'/');$from=sm_env('CGS_EMAIL_FROM');
 if($declared!==$env||!in_array($env,['test','dev','prod'],true))throw new RuntimeException('Email environment missing or mismatched.');
 if(($env==='prod'&&$mode!=='live')||($env!=='prod'&&$mode!=='redirect'))throw new RuntimeException('Email routing not configured safely.');
 if($env!=='prod'&&!filter_var($override,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Email override missing or invalid.');
 if(!filter_var($from,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$from.$override))throw new RuntimeException('Email sender invalid.');
 if(!preg_match('~^https?://(?:[A-Za-z0-9.-]+|\[[0-9a-fA-F:]+\])(?::[0-9]{1,5})?$~D',$origin)||($env==='prod'&&!str_starts_with($origin,'https://')))throw new RuntimeException('Configured public origin invalid.');
 if(!in_array($transport,['mail','outbox'],true)||($env==='prod'&&$transport!=='mail'))throw new RuntimeException('Email transport invalid.');
 $outbox=null;if($transport==='outbox'){$outbox=realpath(sm_env('CGS_EMAIL_OUTBOX'));$root=realpath(__DIR__.'/..');$doc=realpath($_SERVER['DOCUMENT_ROOT']??'')?:dirname($root);if(!$outbox||!is_dir($outbox)||!is_writable($outbox)||$outbox===$root||str_starts_with($outbox,$root.'/')||$outbox===$doc||str_starts_with($outbox,$doc.'/')||((fileperms($outbox)&0077)!==0))throw new RuntimeException('Outbox must be a private writable directory outside the web root (0700).');}
 return compact('env','mode','override','transport','origin','from','outbox')+['base'=>$cfg['base_url']];
}
function sm_link(array $s,string $purpose,string $code): string {
 if(!in_array($purpose,['verify','reset','email_change'],true)||!preg_match('/^[a-f0-9]{48}$/D',$code))throw new InvalidArgumentException('Invalid email link.');
 return $s['origin'].$s['base'].'/shop/?page=account&flow='.$purpose.'#code='.$code;
}
function sm_message(array $s,string $to,string $subject,string $body): array {
 if(!filter_var($to,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$to.$subject))throw new InvalidArgumentException('Invalid email message.');
 $actual=$s['mode']==='redirect'?$s['override']:$to;
 if($s['mode']==='redirect'){$subject='[CGS '.strtoupper($s['env']).'] '.$subject;$body="Environment: ".strtoupper($s['env'])."\nOriginal intended recipient: ".$to."\n\n".$body;}
 return ['to'=>$actual,'subject'=>$subject,'body'=>$body];
}
function sm_send(PDO $p,array $cfg,string $type,string $to,string $subject,string $body): bool {
 $actual=null;$status='failed';try{$s=sm_settings($cfg);$m=sm_message($s,$to,$subject,$body);$actual=$m['to'];
 if($s['transport']==='outbox'){$file=$s['outbox'].'/'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(12)).'.txt';$old=umask(0077);try{$f=fopen($file,'xb');if(!$f)throw new RuntimeException('Outbox write failed');try{$data="To: {$m['to']}\nFrom: {$s['from']}\nSubject: {$m['subject']}\n\n{$m['body']}\n";$ok=fwrite($f,$data)===strlen($data);}finally{fclose($f);}if(!$ok){@unlink($file);throw new RuntimeException('Outbox write failed');}$status='outbox';}finally{umask($old);}}
 else {$ok=mail($m['to'],$m['subject'],$m['body'],['From'=>$s['from'],'Content-Type'=>'text/plain; charset=UTF-8']);$status=$ok?'accepted':'failed';}
 }catch(Throwable $e){error_log('CGS email delivery failed (configuration or transport).');}
 $p->prepare('INSERT INTO cgs_email_events(email_type,intended_recipient,actual_recipient,status) VALUES (?,?,?,?)')->execute([$type,$to,$actual,$status]);return $status!=='failed';
}
function sm_account_email(PDO $p,array $cfg,string $purpose,string $email,string $code): bool {
 try{$s=sm_settings($cfg);$link=sm_link($s,$purpose,$code);}catch(Throwable $e){$p->prepare("INSERT INTO cgs_email_events(email_type,intended_recipient,status) VALUES (?,?,'failed')")->execute([$purpose,$email]);return false;}
 $verify=$purpose==='verify';return sm_send($p,$cfg,$purpose,$email,$verify?'Verify your CGS email address':'Reset your CGS password',"Coherent Golf Supplies\n\n".($verify?'Confirm your email and choose your password.':'Follow this link to choose a new password.')."\n$link\n\nIf the link does not work, open it in your browser or request a new email.\n".($verify?'Expires in 24 hours.':'Expires in 30 minutes.')." Single use. If you did not request this, ignore this message.\n");
}
