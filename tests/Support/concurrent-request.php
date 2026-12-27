<?php

declare(strict_types=1);

/*
 * Ejecuta UNA petición HTTP completa en un proceso PHP propio (con su propia
 * conexión a la base de datos) e imprime el código de estado. Lo usan los tests
 * de concurrencia para solapar peticiones reales; hereda el entorno del test.
 *
 * Uso: php concurrent-request.php METHOD URI TOKEN JSON_BODY
 */

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

[, $method, $uri, $token, $body] = $argv + [null, 'GET', '/', '', ''];

$request = Illuminate\Http\Request::create($uri, $method, [], [], [], [
    'HTTP_AUTHORIZATION' => 'Bearer '.$token,
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
], $body);

$response = $kernel->handle($request);
echo $response->getStatusCode();
$kernel->terminate($request, $response);
