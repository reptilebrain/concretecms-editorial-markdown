<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use RuntimeException;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\User\User;

defined('C5_EXECUTE') or die('Access Denied.');

final class Metadata extends ExportReader
{
    public function __construct(Connection $db)
    {
        if (PHP_SAPI !== 'cli' || app(User::class)->isRegistered()) {
            throw new RuntimeException('Expected an anonymous CLI worker.');
        }
        parent::__construct($db);
        if ((!is_dir($this->dir) && !@mkdir($this->dir, 0700) && !is_dir($this->dir)) || is_link($this->dir)) {
            throw new RuntimeException('Cannot open private object storage.');
        }
    }

    public function stage(string $body): string
    {
        $hash = hash('sha256', $body);
        $folder = $this->dir . '/' . substr($hash, 0, 2);
        if (is_link($folder) || (!is_dir($folder) && !@mkdir($folder, 0700) && !is_dir($folder))) {
            throw new RuntimeException('Cannot create shard');
        }
        $file = "$folder/$hash";
        if (is_link($file)) {
            throw new RuntimeException('Unexpected object link');
        }
        if (!is_file($file) || hash_file('sha256', $file) !== $hash) {
            // Concurrent writers for this digest produce identical bytes. Never unlink the live object.
            $tmp = tempnam($folder, 'stage');
            if ($tmp === false || dirname($tmp) !== $folder) {
                if ($tmp !== false) {
                    unlink($tmp);
                }
                throw new RuntimeException('Cannot stage object in shard');
            }
            try {
                if (file_put_contents($tmp, $body) !== strlen($body) || hash_file('sha256', $tmp) !== $hash
                    || !rename($tmp, $file)) {
                    throw new RuntimeException('Stage failure');
                }
            } finally {
                if (is_file($tmp)) {
                    unlink($tmp);
                }
            }
        }
        return $hash;
    }

    public function publish(string $path, int $generation): bool
    {
        $data = $this->current($path);
        if (!$data) {
            return false;
        }
        return $this->commitSource($path, $generation, $data);
    }

    public function commitSource(string $path, int $generation, array $data): bool
    {
        $digest = $this->stage(ExportStore::payload($data, $this->settings));
        $values = [$data['version'], hash('sha256', $path), $data['fingerprint'], $digest, $this->site, $data['id']];
        // Older withdrawn rows still own the former URL. Only release an inactive owner.
        $this->db->executeStatement(
            "UPDATE EditorialMarkdownExports SET pathHash=CONCAT('withdrawn:',page)
             WHERE site=? AND pathHash=? AND ready=0 AND page<>?",
            [$this->site, $values[1], $data['id']],
        );
        if (!$generation) {
            return 1 === $this->db->executeStatement(
                'INSERT INTO EditorialMarkdownExports(versionID,pathHash,fingerprint,digest,site,page,generation,ready) VALUES(?,?,?,?,?,?,1,1)',
                $values,
            );
        }
        return 1 === $this->db->executeStatement(
            'UPDATE EditorialMarkdownExports SET versionID=?,pathHash=?,fingerprint=?,digest=?,generation=generation+1,ready=1
             WHERE site=? AND page=? AND generation=?',
            [...$values, $generation],
        );
    }
}
