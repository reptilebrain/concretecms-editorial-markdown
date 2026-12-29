<?php

declare(strict_types=1);

use Concrete\Core\Block\BlockType\BlockType;
use Concrete\Core\File\File;
use Concrete\Core\File\Import\FileImporter;
use Concrete\Core\Page\Template;
use Concrete\Core\Page\Type\Type;
use Concrete\Core\Page\Page;
use Concrete\Core\Permission\Access\Access;
use Concrete\Core\Permission\Access\Entity\GroupEntity;
use Concrete\Core\Permission\Key\Key;
use Concrete\Core\User\Group\Group;
use Concrete\Core\User\User;
use Concrete\Package\EditorialMarkdown\Src\EditorialHtml;
use Doctrine\ORM\EntityManagerInterface;

defined('C5_EXECUTE') or die();
$dir = getenv('MARKDOWN_TEST_DIR');
$origin = getenv('EDITORIAL_MARKDOWN_WARM_ORIGIN');
$site = app('site')->getDefault();
if (PHP_SAPI !== 'cli' || !$dir || DIR_BASE !== $dir . '/site/public'
    || $origin !== 'http://127.0.0.1:8901' || rtrim($site->getSiteCanonicalURL(), '/') !== $origin) {
    throw new RuntimeException('Expected disposable installation.');
}
$action = $args[0] ?? '';
$db = app('database')->connection();
$version = $db->fetchOne("SELECT pkgVersion FROM Packages WHERE pkgHandle='editorial_markdown'");
if ($version !== (in_array($action, ['prepare', 'old'], true) ? '0.6.4' : getenv('MARKDOWN_VERSION'))) {
    throw new RuntimeException('Wrong version.');
}
if ($action === 'old') {
    if (app(User::class)->isRegistered()) {
        throw new RuntimeException('Expected guest');
    }
    foreach (['numeric', 'uuid'] as $slug) {
        $ref = file_get_contents("$dir/$slug.ref");
        $html = new EditorialHtml($origin . '/demo', $origin);
        $html->content('<concrete-picture fID="' . $ref . '" alt="Diagram" />');
        $link = new EditorialHtml($origin . '/demo', $origin);
        $actual = $link->content('<a href="{CCM:BASE_URL}/download_file/view_inline/' . $ref . '">Open</a>');
        $id = (int) file_get_contents("$dir/$slug.id");
        if ($actual !== '<a href="' . file_get_contents("$dir/$slug.url") . '">Open</a>' || !isset($link->files()[$id])) {
            throw new RuntimeException('Unexpected previous inline link or dependency.');
        }
    }
} elseif ($action === 'ready') {
    if (!$db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownJobs') && !$db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownSignals')
        && !$db->fetchOne('SELECT MAX(afterID) FROM EditorialMarkdownScan')) {
        touch("$dir/links.ready");
    }
} else {
    app()->instance(User::class, User::getByUserID(USER_SUPER_ID));
    if ($action === 'prepare') {
        foreach (['numeric', 'uuid'] as $slug) {
            $source = "$dir/$slug.png";
            copy(DIR_BASE . '/packages/editorial_markdown/icon.png', $source);
            $v = app(FileImporter::class)->importLocalFile($source, $slug . '.png');
            if (!$v->isApproved()) {
                throw new RuntimeException('Missing file approval');
            }
            $file = $v->getFile();
            if ($slug === 'uuid') {
                $file->generateFileUUID();
                app(EntityManagerInterface::class)->flush();
            }
            $ref = $slug === 'uuid' ? $file->getFileUUID() : $file->getFileID();
            if ($slug === 'uuid' && !preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', (string) $ref)) {
                throw new RuntimeException('Missing file UUID');
            }
            file_put_contents("$dir/$slug.ref", (string) $ref);
            file_put_contents("$dir/$slug.id", (string) $file->getFileID());
            $url = (string) $v->getURL();
            file_put_contents("$dir/$slug.url", str_starts_with($url, '/') ? $origin . $url : $url);
        }
        if (file_get_contents("$dir/uuid.id") === file_get_contents("$dir/numeric.id")) {
            throw new RuntimeException('Same file');
        }
    } elseif ($action === 'seed') {
        $home = Page::getByID($site->getSiteHomePageID());
        foreach (['numeric' => ['numeric', 'numeric'], 'uuid' => ['uuid', 'uuid'], 'mixed' => ['uuid', 'numeric']] as $slug => [$target, $picture]) {
            $link = file_get_contents("$dir/$target.ref");
            $src = file_get_contents("$dir/$picture.ref");
            $page = $home->add(Type::getByHandle('page'), ['cName' => 'Inline ' . $slug,'cHandle' => 'inline-' . $slug], Template::getByHandle('full'));
            $markup = '<figure class="figure-card"><a href="{CCM:BASE_URL}/download_file/view_inline/' . $link . '"><concrete-picture fID="' . $src . '" alt="Diagram" /></a><figcaption>Test caption</figcaption></figure>';
            $page->addBlock(BlockType::getByHandle('content'), 'Main', ['content' => $markup]);
            $page->getVersionObject()->approve();
        }
    } elseif (preg_match('/^(deny|restore)-(uuid|numeric)$/D', $action, $m)) {
        $file = File::getByID((int) file_get_contents("$dir/{$m[2]}.id"));
        if ($m[1] === 'restore') {
            $file->resetPermissions(0);
        } else {
            $file->resetPermissions(1);
            $key = Key::getByHandle('view_file');
            $key->setPermissionObject($file);
            $access = Access::create($key);
            $access->addListItem(GroupEntity::getOrCreate(Group::getByID(GUEST_GROUP_ID)), false, Key::ACCESS_TYPE_EXCLUDE);
            $key->getPermissionAssignmentObject()->assignPermissionAccess($access);
        }
    } else {
        throw new RuntimeException('Unexpected fixture action');
    }
}
echo "Verified inline fixture $action\n";
return 0;
