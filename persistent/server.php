<?php

declare(strict_types=1);

// Dedicated loopback fixture for the bounded, non-pipelined benchmark client only.
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'local' || $argc !== 2) {
    exit(1);
}
$name = $argv[1];
$runtime = null;
if (getenv('KC_SOURCE') !== false && !in_array($name, ['laravel', 'symfony'], true)) {
    require __DIR__.'/integration.php';
    if (str_starts_with($name, 'runtime')) {
        $runtime = new KaririCode\Runtime\Http\HttpMessageFactory();
        $name = 'worker';
    } else {
        $name = 'kariricode';
    }
}
if (in_array($name, ['boot', 'worker'], true)) {
    require 'ReleaseWorker.php';
    $worker = $name === 'worker' ? ReleaseWorker::activate() : null;
    $dispatch = static function ($verb, $uri, $token, $body) use ($worker, $runtime): array {
        $request = $runtime !== null
            ? $runtime->fromSwoole(['request_method'=>$verb, 'request_uri'=>$uri, 'server_protocol'=>'HTTP/1.1'],
                ['host'=>'localhost', 'content-type'=>'application/json'], [], [], null, [], $body)
            : new KaririCode\Http\Message\ServerRequest($verb, $uri, ['Content-Type'=>'application/json'], \KaririCode\Http\Message\Stream::fromString($body));
        $response = ($worker ?? Starter::boot()->kernel)->handle($request);
        return [$response->getStatusCode(), (string) $response->getBody()];
    };
} else {
    require __DIR__.'/../comparison/adapters.php';
    $dispatch = adapter($name);
}
if (!function_exists('opcache_get_status') || !opcache_get_status(false)) {
    throw new RuntimeException('OPcache required');
}
$server = stream_socket_server('tcp://127.0.0.1:0');
$address = stream_socket_get_name($server, false);
echo $address, PHP_EOL;
flush();
$clients = [];
$sequence = 0;
$write = $except = null;
while (true) {
    $read = [$server, ...$clients];
    if (stream_select($read, $write, $except, 60) === false) {
        throw new RuntimeException('select failed');
    }
    foreach ($read as $stream) {
        if ($stream === $server) {
            $client = stream_socket_accept($server, 2);
            stream_set_timeout($client, 5);
            $clients[(int)$client] = $client;
            continue;
        }
        $line = fgets($stream, 256);
        if ($line === false && feof($stream)) {
            unset($clients[(int)$stream]);
            fclose($stream);
            continue;
        }
        if (!preg_match('~^(GET|POST) (/[A-Za-z0-9/]+) HTTP/1\.1\r\n$~D', (string)$line, $match)) {
            throw new RuntimeException('Bad request line');
        }
        $headers = [];
        while (($line = fgets($stream, 256)) !== "\r\n") {
            if (!$line || count($headers) >= 4 || !str_contains($line, ':')) {
                throw new RuntimeException('Bad fixture headers');
            }
            [$key, $value] = explode(':', $line, 2);
            if (isset($headers[$key])) {
                throw new RuntimeException('Duplicate header');
            }
            $headers[$key] = trim($value);
        }
        if (array_keys($headers) !== ['Host', 'Content-Type', 'Authorization', 'Content-Length']
            || $headers['Host'] !== $address || $headers['Content-Type'] !== 'application/json'
            || !preg_match('/^[0-9]{1,3}$/D', $headers['Content-Length'])) {
            throw new RuntimeException('Unexpected fixture headers');
        }
        $length = (int)$headers['Content-Length'];
        $body = $length ? stream_get_contents($stream, $length) : '';
        if (strlen($body) !== $length) {
            throw new RuntimeException('Truncated body');
        }
        [$status, $data] = $dispatch($match[1], $match[2], $headers['Authorization'], $body);
        $reason = match ($status) {
            200 => 'OK', 401 => 'Unauthorized', 404 => 'Not Found', 422 => 'Unprocessable Content',
        };
        ++$sequence;
        $out = "HTTP/1.1 $status $reason\r\nContent-Type: application/json\r\n"
            ."Content-Length: ".strlen($data)."\r\nX-Sequence: $sequence\r\n\r\n$data";
        if (fwrite($stream, $out) !== strlen($out)) {
            throw new RuntimeException('Short response');
        }
    }
}
