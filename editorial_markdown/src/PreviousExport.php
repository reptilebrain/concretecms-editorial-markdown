<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

defined('C5_EXECUTE') or die('Access Denied.');

// Read-only bridge for unmodified 0.5.2, 0.6.0, 0.6.1, 0.6.2, 0.6.3, 0.6.4 and 0.6.5 exports while the normal worker catches up.
final class PreviousExport
{
    private const CURRENT_HTML = '38b2b24c724a955a205c4c79be2859232649eb03055f1d147cb89f24e75584df';
    private const HTML_063 = '7133bf84d62b338eb204dc2a54149a670479a3d9283da24f497e05eccd069a56';
    private const HTML_062 = 'ae2b6fb00c383314d63764ba6162060df3c134cfe6d5c05b54d0b6b4ca3aa46e';
    private const CURRENT_STATIC = 'd27f7e58ae7aa49fe29e74d2858f7af11e2578163ffad7b95876dcd15fb0a869';
    private const PRIOR_STATIC = 'c55ea3e8e1913d54eb04a9cdc6d098918ad90dc90bbf652fc52d8c7d1a42de9a';
    private const HTML_061 = '8c16287b28d6f4f54e3898226ad089ab538ccf868c4799c67215d9bca3399a4d';
    private const PRIOR_HTML = 'aa7a191d523b8b4c9492a8cc3ef1ae1cfed60fdb8333eea10015716ec0c288b6';
    private const SOURCE_063 = '0dc4d8205bffb41fa3c2df33a3603ef66c41db1b5e61dac8bcda746959e4b8a9';
    private const SOURCE = '1237441c7d21ecb5873eaee5127a91a71001ce43ec447d8e2e50352fcdc54dc8';
    private const STORE = '789c5b211ba88008bc9abcc4de9b48640668397a16a43dbf7ad6d06d832a3f17';
    private const CORE = '7fde97a01a6b70901663ccb406a61493bb29cd3629e5d2f41b5be44dad2885f7';
    private const LIST = '8e74335c04f1b645d447bd0fb3308468c28ea9b51cfe371daceb1d6f61433ec3';

    public static function matches(array $inputs, string $fingerprint, string $digest): bool
    {
        if ($inputs[4] !== self::CURRENT_HTML) {
            return false;
        }
        [$settings, $data, $adapters] = $inputs;
        // Map only the stock adapter. Keep live block output and any custom HTML converter.
        $stockHtml = isset($adapters['html']) && !array_key_exists('html', $settings['block_converters'] ?? []);
        if ($stockHtml && $adapters['html'] !== self::CURRENT_STATIC) {
            return false;
        }
        // Only the converter lock changed since 0.6.4. Keep every live source input.
        $lock065 = match ($inputs[6]) {
            'ea35bfb46a6f9e3b30b821880ccfa2bd85e401a52848f4c8579c12feb66f765f' => '9df8a4796e148bd5567e895f72b70bbe0c155d32039cdac42edf59244740b6e8',
            '14580b148bfd10c62a14fb1c6669a4bc26e35349f11aa30d194c14891acdd766' => '9205b852cf6ec847a811d79b376e0a92a015de60b95514af25d619fdfc74accb',
            default => null,
        };
        $lock064 = match ($lock065 ?? $inputs[6]) {
            '9df8a4796e148bd5567e895f72b70bbe0c155d32039cdac42edf59244740b6e8' => '62f27b82fb0097cf1cd5c9f40d5759c563568704e7b23792644cd29e1676efbf',
            '9205b852cf6ec847a811d79b376e0a92a015de60b95514af25d619fdfc74accb' => '6f021bee48d464d30b4086e25a12123334f51f2923ebe9695118ab6c32b60fbd',
            default => null,
        };
        foreach (array_filter([$lock065, $lock064]) as $lock) {
            $previous = $inputs;
            $previous[6] = $lock;
            if (hash('sha256', serialize($previous)) === $fingerprint) {
                return hash('sha256', ExportStore::payload($data, $settings)) === $digest;
            }
        }
        // Compare with the released renderer only when the current payload still matches.
        $inputs[4] = self::HTML_063;
        $inputs[3] = self::SOURCE_063;
        if (hash('sha256', serialize($inputs)) === $fingerprint) {
            return hash('sha256', ExportStore::payload($data, $settings)) === $digest;
        }
        // Only the released operator lock and Dashboard metadata can cross this dependency update.
        // Re-render with the current converter before accepting any old bytes.
        $priorLock = match ($lock064 ?? $inputs[6]) {
            '62f27b82fb0097cf1cd5c9f40d5759c563568704e7b23792644cd29e1676efbf' => 'cbf73672c3e2604774b199553ca29a58b7b032a8dd693e298b709fb14a28f7ac',
            '6f021bee48d464d30b4086e25a12123334f51f2923ebe9695118ab6c32b60fbd' => 'ba0b5463d2c7919ca97e6e66f47b114fab765c48b7fcc7797682481129aac9d2',
            default => null,
        };
        if ($priorLock !== null) {
            $previous = $inputs;
            $previous[6] = $priorLock;
            if (hash('sha256', serialize($previous)) === $fingerprint) {
                return hash('sha256', ExportStore::payload($data, $settings)) === $digest;
            }
        }
        // 0.6.2 used the current static adapter and the previous renderer.
        $inputs[4] = self::HTML_062;
        if (hash('sha256', serialize($inputs)) === $fingerprint) {
            return hash('sha256', ExportStore::payload($data, $settings)) === $digest;
        }
        if ($stockHtml) {
            $inputs[2]['html'] = self::PRIOR_STATIC;
        }
        foreach ([self::HTML_061, self::PRIOR_HTML] as $renderer) {
            $inputs[4] = $renderer;
            if (hash('sha256', serialize($inputs)) === $fingerprint) {
                return hash('sha256', ExportStore::payload($data, $settings)) === $digest;
            }
        }
        // 0.5.2 also used different source, store and built-in adapter revisions.
        // Keep the live settings, version, files, block output, custom adapters and dependency lock.
        foreach ($inputs[2] as $type => $hash) {
            if (!array_key_exists($type, $settings['block_converters'] ?? [])) {
                $inputs[2][$type] = match ($type) {
                    'faq', 'youtube', 'file', 'feature', 'testimonial', 'google_map', 'horizontal_rule' => self::CORE,
                    'page_list' => self::LIST,
                    default => $hash,
                };
            }
        }
        $inputs[4] = self::PRIOR_HTML;
        $inputs[3] = self::SOURCE;
        $inputs[5] = self::STORE;
        return hash('sha256', serialize($inputs)) === $fingerprint
            && hash('sha256', ExportStore::payload($data, $settings)) === $digest;
    }
}
