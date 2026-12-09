<?php
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$file = __DIR__ . '/../' . ltrim($uri, '/');
$docroot = '/home/user/.cache/wsm-live/wp';
$target = $docroot . $uri;
if ($uri !== '/' && is_file($target)) { return false; }
require $docroot . '/index.php';
