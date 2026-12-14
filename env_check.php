<?php
header('Content-Type: text/plain');

echo "getenv: ";
var_dump(getenv('CGS_ENVIRONMENT'));

echo "SERVER: ";
var_dump($_SERVER['CGS_ENVIRONMENT'] ?? null);

echo "ENV: ";
var_dump($_ENV['CGS_ENVIRONMENT'] ?? null);

echo "REDIRECT: ";
var_dump($_SERVER['REDIRECT_CGS_ENVIRONMENT'] ?? null);
