<?php

declare(strict_types=1);

use Concrete\Core\User\User;
use Concrete\Package\EditorialMarkdown\Src\GuestVerifier;

// Install outside the document root. Only the dedicated pool sets this local environment variable.
$root = getenv('EDITORIAL_MARKDOWN_ROOT', true);
if (PHP_SAPI !== 'fpm-fcgi' || !$root || realpath($root) !== $root || $_SERVER['REQUEST_METHOD'] !== 'POST'
    || !empty($_COOKIE) || isset($_SERVER['HTTP_AUTHORIZATION']) || empty($_SERVER['VERIFY_MAC'])
    || defined('C5_EXECUTE') || defined('DIR_BASE')) {
    http_response_code(404);
    exit;
}
define('DIR_BASE', $root);
define('C5_ENVIRONMENT_ONLY', true);
$_SERVER['SCRIPT_FILENAME'] = DIR_BASE . '/index.php';
require DIR_BASE . '/concrete/dispatcher.php';

$config = app('config');
$key = $config->get('editorial_markdown_discovery.key');
$input = file_get_contents('php://input', false, null, 0, 65536);
if (!is_string($input) || strlen($input) >= 65536 || !is_string($key) || !preg_match('/^[a-f0-9]{64}$/D', $key)
    || !hash_equals(hash_hmac('sha256', $input, $key), $_SERVER['VERIFY_MAC'])
    || $config->get('editorial_markdown_discovery.verifier') !== 'fpm'
    || $config->get('editorial_markdown_discovery.script') !== __FILE__
    || app(User::class)->isRegistered()) {
    http_response_code(403);
    exit;
}
[$nonce, $params, $after, $ids] = json_decode($input, true, 4, JSON_THROW_ON_ERROR);
if ($params === ['probe' => true] && $after === 0 && $ids === []) {
    $items = GuestVerifier::runtime();
} elseif (app('config/database')->get('editorial_markdown::delivery.incremental', false)
    && app('config/database')->get('editorial_markdown::pilot.enabled', false)
    && GuestVerifier::backend() === 'fpm') {
    $items = GuestVerifier::evaluate($params, $after, $ids);
} else {
    http_response_code(403);
    exit;
}
header('Content-Type: application/json');
echo json_encode(['nonce' => $nonce, 'verified' => $items], JSON_THROW_ON_ERROR);
