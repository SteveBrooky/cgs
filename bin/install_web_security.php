<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);$file=$root.'/.htaccess';$start='# BEGIN CGS SECURITY 5.2.3';$end='# END CGS SECURITY 5.2.3';
$block=<<<'APACHE'
# BEGIN CGS SECURITY 5.2.3
# Fail closed if mod_rewrite or its AllowOverride permission is unavailable.
Options -Indexes -MultiViews
RewriteEngine On
# Permit only the front controllers and secure assisted review and trusted static assets.
RewriteRule !^(?:|index\.php|shop/?|shop/index\.php|shop/assisted\.php|assets/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.(?:css|js|png|jpe?g|gif|webp|svg|ico|woff2?))$ - [F,END]
# END CGS SECURITY 5.2.3
APACHE;
if(!in_array($argv[1]??'', ['--preview','--apply'],true)){fwrite(STDERR,"Use --preview or --apply\n");exit(1);}
if(is_link($file)||(file_exists($file)&&!is_file($file))){fwrite(STDERR,"Unsafe .htaccess path\n");exit(1);}
$old=is_file($file)?file_get_contents($file):'';if($old===false)exit(1);
if(str_contains($old,$start)||str_contains($old,$end)){
    if(str_starts_with($old,$block."\n")){echo "CGS security block already installed.\n";exit;}
    fwrite(STDERR,"Existing or modified security marker: review .htaccess manually.\n");exit(1);
}
$new=$block."\n\n".$old;
if($argv[1]==='--preview'){echo $block,"\nExisting directives will be retained. No file written.\n";exit;}
$tmp=tempnam($root,'.cgs-security-');if($tmp===false)exit(1);
if(file_put_contents($tmp,$new)!==strlen($new)||!chmod($tmp,is_file($file)?(fileperms($file)&0777):0644)||!rename($tmp,$file)){@unlink($tmp);fwrite(STDERR,"Unable to install .htaccess\n");exit(1);}
echo "Root security rules installed; existing directives preserved. Verify HTTP access immediately.\n";
