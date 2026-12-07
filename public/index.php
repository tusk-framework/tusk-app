<?php

use App\Http\InvalidJsonResponse;
use App\Http\RequestBodyParser;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\UploadedFile;

require __DIR__.'/../vendor/autoload.php';

$application = require __DIR__.'/../bootstrap/app.php';
$headers = function_exists('getallheaders') ? getallheaders() : [];
$contentType = $headers['Content-Type'] ?? $headers['content-type'] ?? $_SERVER['CONTENT_TYPE'] ?? '';
$maxBodyBytes = max(1, (int) \Tusk\Config\Env::get('APP_MAX_BODY_BYTES', 1_048_576));
$rawBody = file_get_contents('php://input', false, null, 0, $maxBodyBytes + 1);
if ($rawBody !== false && strlen($rawBody) > $maxBodyBytes) {
    http_response_code(413);
    header('Content-Type: application/problem+json');
    echo json_encode([
        'type' => 'about:blank',
        'title' => 'Payload Too Large',
        'status' => 413,
        'detail' => 'Request body exceeds maximum allowed size.',
        'instance' => parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/',
    ], JSON_THROW_ON_ERROR);

    return;
}
try {
    $parsedBody = (new RequestBodyParser)->parse((string) $contentType, $rawBody === false ? '' : $rawBody, $_POST);
} catch (JsonException|UnexpectedValueException) {
    $response = InvalidJsonResponse::forPath(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    http_response_code($response->getStatusCode());
    header('Content-Type: '.$response->getHeaderLine('Content-Type'));
    echo $response->getBody();

    return;
}
$normalizeUpload = static function (array $file) use (&$normalizeUpload) {
    $tmpName = $file['tmp_name'] ?? null;

    if (is_array($tmpName)) {
        $uploads = [];
        foreach ($tmpName as $key => $nestedTmpName) {
            $uploads[$key] = $normalizeUpload([
                'name' => $file['name'][$key] ?? null,
                'type' => $file['type'][$key] ?? null,
                'tmp_name' => $nestedTmpName,
                'error' => $file['error'][$key] ?? UPLOAD_ERR_NO_FILE,
                'size' => $file['size'][$key] ?? 0,
            ]);
        }

        return $uploads;
    }

    return new UploadedFile(
        (string) ($tmpName ?? ''),
        (int) ($file['size'] ?? 0),
        (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE),
        $file['name'] ?? null,
        $file['type'] ?? null,
    );
};
$uploadedFiles = [];
foreach ($_FILES as $field => $file) {
    $uploadedFiles[$field] = $normalizeUpload($file);
}
$request = new ServerRequest(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $_SERVER['REQUEST_URI'] ?? '/',
    $headers,
    $rawBody === false ? '' : $rawBody,
    '1.1',
    $_SERVER,
);
$request = $request
    ->withQueryParams($_GET)
    ->withParsedBody($parsedBody)
    ->withCookieParams($_COOKIE)
    ->withUploadedFiles($uploadedFiles);
$response = $application->handle($request);
http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    foreach ($values as $value) {
        header($name.': '.$value, false);
    }
}
echo $response->getBody();
