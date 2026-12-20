<?php

declare(strict_types=1);

use Concrete\Package\EditorialMarkdown\Src\GuestVerifier;

defined('C5_EXECUTE') or die('Access Denied.');

if (PHP_SAPI !== 'cli' || app(Concrete\Core\User\User::class)->isRegistered()) {
    throw new RuntimeException('Guest verification unavailable.');
}
[$params, $after, $ids] = json_decode(stream_get_contents(STDIN), true, 4, JSON_THROW_ON_ERROR);
if ($params === ['probe' => true] && $after === 0 && $ids === []) {
    $items = GuestVerifier::runtime();
} elseif (app('config/database')->get('editorial_markdown::delivery.incremental', false)) {
    $items = GuestVerifier::evaluate($params, $after, $ids);
} else {
    throw new RuntimeException('Guest verification unavailable.');
}
echo json_encode(['verified' => $items], JSON_THROW_ON_ERROR);
return 0;
