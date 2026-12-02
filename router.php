<?php

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/') {
    header('Location: /Frontend/index.html');
    return;
}

$file = realpath($_SERVER['SCRIPT_FILENAME']);
foreach (['Frontend', 'Assets', 'backend'] as $directory) {
    $prefix = __DIR__ . DIRECTORY_SEPARATOR . $directory . DIRECTORY_SEPARATOR;
    if ($file !== false && str_starts_with($file, $prefix)) {
        return false;
    }
}

http_response_code(404);
echo 'Not found';
