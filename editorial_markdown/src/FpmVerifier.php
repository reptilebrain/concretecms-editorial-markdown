<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use RuntimeException;

defined('C5_EXECUTE') or die('Access Denied.');

// Single FastCGI responder request. Only operator-owned paths and fixed CGI parameters are sent.
final class FpmVerifier
{
    public static function verify(array $params, int $after, array $ids): array
    {
        $config = app('config');
        $socket = $config->get('editorial_markdown_discovery.socket');
        $script = $config->get('editorial_markdown_discovery.script');
        $key = $config->get('editorial_markdown_discovery.key');
        if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D', $key)
            || !is_string($socket) || !str_starts_with($socket, '/') || strlen($socket) > 103
            || !is_string($script) || !str_starts_with($script, '/') || basename($script) !== 'verify-catalog.php'
            || realpath($script) !== $script || str_starts_with($script, realpath(DIR_BASE) . '/')
            || !file_exists($socket) || filetype($socket) !== 'socket') {
            throw new RuntimeException('Invalid verifier configuration.');
        }
        $nonce = bin2hex(random_bytes(16));
        $input = json_encode([$nonce, $params, $after, $ids], JSON_THROW_ON_ERROR);
        $env = '';
        foreach ([
            'SCRIPT_FILENAME' => $script,
            'REQUEST_METHOD' => 'POST',
            'CONTENT_TYPE' => 'application/json',
            'CONTENT_LENGTH' => (string) strlen($input),
            'SERVER_PROTOCOL' => 'HTTP/1.1',
            'SERVER_NAME' => 'localhost',
            'SERVER_PORT' => '80',
            'HTTP_HOST' => 'localhost',
            'REMOTE_ADDR' => '127.0.0.1',
            'SCRIPT_NAME' => '/index.php',
            'REQUEST_URI' => '/',
            'VERIFY_MAC' => hash_hmac('sha256', $input, $key),
        ] as $name => $value) {
            $length = strlen($value);
            $env .= chr(strlen($name)) . ($length < 128 ? chr($length) : pack('N', $length | 0x80000000)) . $name . $value;
        }
        $data = self::record(1, pack('nCxxxxx', 1, 0)) . self::record(4, $env) . self::record(4, '')
            . self::record(5, $input) . self::record(5, '');
        $deadline = hrtime(true) + 10_000_000_000;
        $stream = stream_socket_client('unix://' . $socket, $errno, $error, 2);
        if (!$stream) {
            throw new RuntimeException('Guest verifier unavailable.');
        }
        try {
            self::timeout($stream, $deadline);
            if (fwrite($stream, $data) !== strlen($data)) {
                throw new RuntimeException('Incomplete verifier request.');
            }
            $reply = self::response($stream, $deadline);
        } finally {
            fclose($stream);
        }
        $result = json_decode($reply, true, 8, JSON_THROW_ON_ERROR);
        if (($result['nonce'] ?? null) !== $nonce || !is_array($result['verified'] ?? null)) {
            throw new RuntimeException('Invalid guest response.');
        }

        return $result['verified'];
    }

    private static function record(int $type, string $body): string
    {
        if (strlen($body) > 65535) {
            throw new RuntimeException('Oversized FastCGI record.');
        }

        return pack('CCnnCC', 1, $type, 1, strlen($body), 0, 0) . $body;
    }

    private static function timeout($stream, int $deadline): void
    {
        $us = intdiv($deadline - hrtime(true), 1000);
        if ($us <= 0 || !stream_set_timeout($stream, intdiv($us, 1000000), $us % 1000000)) {
            throw new RuntimeException('Guest verification timeout.');
        }
    }

    private static function read($stream, int $length, int $deadline): string
    {
        $data = '';
        while (strlen($data) < $length) {
            self::timeout($stream, $deadline);
            $chunk = fread($stream, $length - strlen($data));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Incomplete guest response.');
            }
            $data .= $chunk;
        }

        return $data;
    }

    private static function response($stream, int $deadline): string
    {
        $reply = '';
        do {
            $h = unpack('Cversion/Ctype/nid/nsize/Cpad/Creserved', self::read($stream, 8, $deadline));
            if ($h['version'] !== 1 || $h['id'] !== 1 || !in_array($h['type'], [3, 6], true)) {
                throw new RuntimeException('Unexpected FastCGI record.');
            }
            $body = self::read($stream, $h['size'], $deadline);
            self::read($stream, $h['pad'], $deadline);
            if ($h['type'] === 6) {
                $reply .= $body;
            }
            if (strlen($reply) > 4000000) {
                throw new RuntimeException('Oversized guest response.');
            }
        } while ($h['type'] !== 3);
        $parts = explode("\r\n\r\n", $reply, 2);
        if (strlen($body) !== 8 || substr($body, 0, 5) !== str_repeat("\0", 5)
            || count($parts) !== 2 || preg_match('/^Status:/mi', $parts[0])
            || !preg_match('/^Content-Type: application\/json\b/im', $parts[0])) {
            throw new RuntimeException('Guest verification failed.');
        }

        return $parts[1];
    }
}
