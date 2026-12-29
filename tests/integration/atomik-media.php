<?php

declare(strict_types=1);

use Concrete\Core\File\File;
use Concrete\Core\Permission\Access\Access;
use Concrete\Core\Permission\Access\Entity\GroupEntity;
use Concrete\Core\Permission\Key\Key;
use Concrete\Core\User\Group\Group;
use Concrete\Core\User\User;

defined('C5_EXECUTE') or die('Run inside the disposable Atomik integration suite.');

// c5:exec in the disposable site only. Probe the independent guest web server
// after changing actual Concrete file permissions. No export between phases.
$dir = getenv('MARKDOWN_TEST_DIR');
$origin = getenv('EDITORIAL_MARKDOWN_WARM_ORIGIN');
$mode = $args[0] ?? '';
$phase = $args[1] ?? '';
if (PHP_SAPI !== 'cli' || !$dir || DIR_BASE !== $dir . '/site/public'
    || $origin !== 'http://127.0.0.1:8901' || rtrim(app('site')->getDefault()->getSiteCanonicalURL(), '/') !== $origin
    || !in_array($mode, ['direct', 'incremental'], true)
    || !preg_match('/^(initial|(?:deny|restore)-(hero|gallery|logos|slider))$/D', $phase)) {
    throw new RuntimeException('Unexpected media fixture.');
}
$reference = json_decode(file_get_contents("/tmp/results/$mode.json"), true, 512, JSON_THROW_ON_ERROR);
$files = ['hero' => 'people-01.jpg', 'gallery' => 'gallery-shoes.jpg', 'logos' => 'logo-02.png', 'slider' => 'collaboration-01.jpg'];
$deny = str_starts_with($phase, 'deny-');
$shared = in_array($phase, ['deny-hero', 'deny-slider'], true);
if ($phase !== 'initial') {
    app()->instance(User::class, User::getByUserID(USER_SUPER_ID));
    $name = $files[explode('-', $phase)[1]];
    $ids = app('database')->connection()->fetchFirstColumn(
        'SELECT fID FROM FileVersions WHERE fvFilename = ? AND fvIsApproved = 1',
        [$name],
    );
    if (count($ids) !== 1 || !($file = File::getByID((int) $ids[0])) || $file->getApprovedVersion()->getFileName() !== $name) {
        throw new RuntimeException("Unexpected file for $phase");
    }
    $file->resetPermissions($deny ? 1 : 0);
    if ($deny) {
        $key = Key::getByHandle('view_file');
        $key->setPermissionObject($file);
        $access = Access::create($key);
        $access->addListItem(GroupEntity::getOrCreate(Group::getByID(GUEST_GROUP_ID)), false, Key::ACCESS_TYPE_EXCLUDE);
        $key->getPermissionAssignmentObject()->assignPermissionAccess($access);
    }
}
$expected = $reference['listed'];
$requests = ['/index.md' => !$deny, '/about.md' => !$shared, '/about/contact.md' => true, '/llms-index.txt' => true];
if ($mode === 'incremental') {
    $requests['/llms-index.txt?tree=@'] = !$deny;
}
foreach ($requests as $url => $visible) {
    $body = @file_get_contents($origin . $url, false, stream_context_create(['http' => [
        'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30,
    ]]));
    $status = (int) explode(' ', $http_response_header[0] ?? ' 0')[1];
    $private = (bool) preg_grep('/^Cache-Control:.*\bno-store\b/i', $http_response_header ?? []);
    printf("Media HTTP %s %s %s %d %d %d\n", $mode, $phase, $url, $status, $private, is_string($body) ? strlen($body) : -1);
    if (!$private || !is_string($body) || $status !== ($visible ? 200 : 404) || ($visible ? $body === '' : $body !== '')) {
        throw new RuntimeException("Unexpected media response at $url");
    }
    if (!$visible) {
        $expected = array_diff($expected, [$url]);
        continue;
    }
    if ($url === '/llms-index.txt') {
        preg_match_all('~\\]\\(<?' . preg_quote($origin, '~') . '(/[a-zA-Z0-9_./-]+\\.md)>?\\)~', $body, $links);
        sort($expected);
        sort($links[1]);
        if ($links[1] !== $expected) {
            throw new RuntimeException('Unexpected media index membership.');
        }
    } elseif (str_ends_with($url, '.md')) {
        $path = $url === '/index.md' ? '/' : substr($url, 0, -3);
        if (hash('sha256', $body) !== $reference['rows'][$path][10]) {
            throw new RuntimeException("Changed public document $url");
        }
        if ($url === '/index.md') {
            foreach ([...array_values($files), 'Gallery Caption 1', 'Hover Caption 1', 'Override the digital divide',
                'Collaboratively administrate complex', 'collaboration-03.jpg', 'gallery-headphones.jpg', 'logo-04.png'] as $label) {
                if (!str_contains($body, $label)) {
                    throw new RuntimeException("Missing demo field $label");
                }
            }
            if (substr_count($body, 'people-01.jpg') < 2 || str_contains($body, 'hero-01.jpg')) {
                throw new RuntimeException('Unexpected hero area selection.');
            }
        } elseif ($url === '/about.md' && (!str_contains($body, 'collaboration-01.jpg')
            || !str_contains($body, 'Collaboratively administrate complex') || preg_match('/^>\h*$/m', $body))) {
            throw new RuntimeException('Unexpected About slider or quote.');
        }
    } elseif (hash('sha256', $body) !== $reference['timings']['root'][0][3]) {
        throw new RuntimeException('Tree root changed after recovery.');
    }
}
echo "Verified Atomik media $mode $phase\n";
return 0;
