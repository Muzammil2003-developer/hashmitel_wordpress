<?php
// ISP360 speed router for PHP built-in server: gzip + long cache for static assets.
// Run: php -S localhost:8080 router.php
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$file = __DIR__ . $uri;
if ($uri !== '/' && is_file($file) && basename($file) !== 'router.php') {
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $mimes = ['css'=>'text/css','js'=>'application/javascript','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','svg'=>'image/svg+xml','woff'=>'font/woff','woff2'=>'font/woff2','ttf'=>'font/ttf','ico'=>'image/x-icon','json'=>'application/json','txt'=>'text/plain','xml'=>'application/xml'];
    $mime = $mimes[$ext] ?? mime_content_type($file);
    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=31536000, immutable');
    header('ETag: "' . md5_file($file) . '"');
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH'], '"') === md5_file($file)) {
        http_response_code(304); return true;
    }
    $data = file_get_contents($file);
    if (in_array($ext, ['css','js','svg','json','txt','xml'], true)
        && strpos($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip') !== false) {
        $data = gzencode($data, 6);
        header('Content-Encoding: gzip');
        header('Vary: Accept-Encoding');
    }
    header('Content-Length: ' . strlen($data));
    echo $data;
    return true;
}
if (strpos($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip') !== false) {
    ob_start('ob_gzhandler');
}
require __DIR__ . '/index.php';
