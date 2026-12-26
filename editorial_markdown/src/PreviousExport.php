<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

defined('C5_EXECUTE') or die('Access Denied.');

// Read-only bridge for unmodified 0.5.2 exports while the normal worker catches up.
final class PreviousExport
{
    private const SOURCE = '1237441c7d21ecb5873eaee5127a91a71001ce43ec447d8e2e50352fcdc54dc8';
    private const STORE = '789c5b211ba88008bc9abcc4de9b48640668397a16a43dbf7ad6d06d832a3f17';
    private const CORE = '7fde97a01a6b70901663ccb406a61493bb29cd3629e5d2f41b5be44dad2885f7';
    private const LIST = '8e74335c04f1b645d447bd0fb3308468c28ea9b51cfe371daceb1d6f61433ec3';

    public static function matches(array $inputs, string $fingerprint, string $digest): bool
    {
        [$settings, $data, $adapters] = $inputs;
        // Keep the live settings, version, files, block output, custom adapters and dependency lock.
        foreach ($adapters as $type => $hash) {
            if (!array_key_exists($type, $settings['block_converters'] ?? [])) {
                $inputs[2][$type] = match ($type) {
                    'faq', 'youtube', 'file', 'feature', 'testimonial', 'google_map', 'horizontal_rule' => self::CORE,
                    'page_list' => self::LIST,
                    default => $hash,
                };
            }
        }
        $inputs[3] = self::SOURCE;
        $inputs[5] = self::STORE;
        return hash('sha256', serialize($inputs)) === $fingerprint
            && hash('sha256', ExportStore::payload($data, $settings)) === $digest;
    }
}
