<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Page\Page;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

defined('C5_EXECUTE') or die('Access Denied.');

final class TreeIndex
{
    public const CANDIDATES = 50;

    private const BRANCH = '~^(?:@|[a-z0-9_-]+(?:/[a-z0-9_-]+){0,7})$~D';

    public static function rootUrl(string $origin, array $settings): ?string
    {
        if (empty($settings['enabled']) || !empty($settings['html_only']) || !($settings['text_index'] ?? true)
            || ($settings['index_path'] ?? null) !== DirectCatalog::INDEX
            || !extension_loaded('sodium') || !preg_match('/^[a-f0-9]{64}$/D', $settings['catalog_key'] ?? '')
            || !filter_var($origin, FILTER_VALIDATE_URL) || !preg_match('~^https?://[a-z0-9.\[\]:_-]+$~iD', $origin)
            || DirectCatalog::route(DirectCatalog::INDEX) !== DirectCatalog::INDEX) {
            return null;
        }
        return $origin . DirectCatalog::INDEX . '?tree=@';
    }

    public static function entry(string $url): string
    {
        return '- [Browse by section](' . $url . '): Follow Explore into a section, Next pages for more results, and page titles to read Markdown.';
    }

    public static function description(string $text): string
    {
        $text = trim(preg_replace('/[\p{C}\s]+/u', ' ', strip_tags($text)) ?? '');
        return EditorialHtml::label(mb_strlen($text) > 140 ? rtrim(mb_substr($text, 0, 139)) . '…' : $text);
    }

    public static function respond(Request $request, array $settings, string $query): Response
    {
        $site = app('site')->getDefault();
        $home = (int) $site->getSiteHomePageID();
        $origin = rtrim($site->getSiteCanonicalURL(), '/');
        $base = $origin . DirectCatalog::INDEX . '?tree=';
        if ($request->getSchemeAndHttpHost() !== $origin
            || $request->getRequestUri() !== DirectCatalog::INDEX . '?' . $query) {
            return Catalog::response($request, 404, '');
        }
        $parts = explode('&cursor=', substr($query, 5), 2);
        $branch = self::requestedBranch($parts[0]);
        if ($branch === null) {
            return Catalog::response($request, 400);
        }
        $secret = $settings['catalog_key'] ?? '';
        if (!extension_loaded('sodium') || !preg_match('/^[a-f0-9]{64}$/D', $secret)) {
            return Catalog::response($request, 503);
        }
        $key = hex2bin($secret);
        $page = $branch === '@' ? Page::getByID($home, 'ACTIVE') : Page::getByPath('/' . $branch, 'ACTIVE');
        if (!$page || $page->isError()) {
            return Catalog::response($request, 404, '');
        }
        $parent = (int) $page->getCollectionID();
        $scope = hash('sha256', serialize([$base, $branch, $parent, $site->getSiteID(), $settings]));
        $after = isset($parts[1]) ? self::resume($parts[1], $scope, $key) : 0;
        if ($after === null) {
            return Catalog::response($request, 400);
        }
        $params = ['tree' => true, 'limit' => self::CANDIDATES, 'parent' => $parent];
        [$items, $last, $more] = CatalogScan::verified($params, $after, front: true);
        $trail = self::trail($parent, $home);
        if (!$trail || self::branch($trail[$parent]) !== $branch) {
            return Catalog::response($request, 404, '');
        }
        $crumbs = [];
        foreach ($trail as $ancestor) {
            $crumbs[] = self::link($ancestor['title'], $base . self::branch($ancestor));
        }
        $lines = ['# ' . EditorialHtml::label($trail[$parent]['title']), '', implode(' > ', $crumbs), ''];
        if (isset($trail[$parent]['markdown'])) {
            $lines[] = self::link('Read page', $trail[$parent]['markdown']);
            $lines[] = '';
        } elseif (!isset(CatalogScan::sections([$parent])[$parent])) {
            // A guessed URL must not expose an empty or private-only section.
            return Catalog::response($request, 404, '');
        }
        if ($branch === '@' && $after === 0) {
            $lines[] = 'Explore links show selected sections. For all listed pages, see the '
                . self::link('Complete index', $origin . DirectCatalog::INDEX) . '.';
            $lines[] = '';
        }
        $lines[] = '## Children';
        $lines[] = '';
        $paths = [];
        if (count($trail) < 9) {
            foreach ($items as $id => $item) {
                if ($item['up'] === $parent && ($path = self::branch($item)) !== null) {
                    $paths[$id] = $path;
                }
            }
        }
        $sections = CatalogScan::sections(array_keys($paths));
        $listed = false;
        foreach ($items as $id => $item) {
            if ($item['up'] !== $parent) {
                continue;
            }
            if (!isset($item['markdown']) && !isset($sections[$id], $paths[$id])) {
                continue;
            }
            $line = '- ' . (isset($item['markdown'])
                ? self::link($item['title'], $item['markdown'])
                : EditorialHtml::label($item['title']));
            if (isset($sections[$id], $paths[$id])) {
                $line .= ' · ' . self::link('Explore', $base . $paths[$id]);
                if (($item['description'] ?? '') !== '') {
                    $line .= ' — ' . $item['description'];
                }
            }
            $listed = true;
            $lines[] = $line;
        }
        if (!$listed && !$more) {
            $lines[] = $after ? 'No more public pages in this section.' : 'No public pages in this section.';
        }
        if ($more) {
            if ($last <= $after) {
                return Catalog::response($request, 503);
            }
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $payload = json_encode([$scope, time() + 900, $last], JSON_THROW_ON_ERROR);
            $token = sodium_bin2base64($nonce . sodium_crypto_secretbox($payload, $nonce, $key), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            $next = $base . $branch . '&cursor=' . $token;
            $lines[] = '';
            $lines[] = '- ' . self::link('Next pages', $next);
        }
        $body = implode("\n", $lines) . "\n";
        if (strlen($body) > 65536 || !DirectReader::current($settings)) {
            return Catalog::response($request, 503);
        }
        $response = Catalog::response($request, 200, $body);
        $response->headers->set('Content-Type', 'text/plain; charset=utf-8');
        if (isset($next)) {
            $response->headers->set('Link', '<' . $next . '>; rel="next"');
        }
        return $response;
    }

    private static function requestedBranch(string $value): ?string
    {
        // Normalize only the root marker. Section paths and cursors stay literal.
        if ($value === '%40') {
            return '@';
        }
        return strlen($value) <= 512 && preg_match(self::BRANCH, $value) ? $value : null;
    }

    private static function trail(int $parent, int $home): array
    {
        // Only collect IDs here. Every label and parent relationship needs both guest checks.
        $ids = [];
        for ($id = $parent; $id > 0 && count($ids) < 9; $id = (int) $page->getCollectionParentID()) {
            $page = Page::getByID($id, 'ACTIVE');
            if (!$page || $page->isError() || isset($ids[$id])) {
                return [];
            }
            $ids[$id] = $id;
            if ($id === $home) {
                break;
            }
        }
        if (!isset($ids[$home])) {
            return [];
        }
        [$verified] = CatalogScan::verified(['tree' => true, 'trail' => array_values($ids), 'limit' => self::CANDIDATES], 0, front: true);
        $trail = [];
        $previous = null;
        foreach (array_reverse($ids) as $id) {
            $item = $verified[$id] ?? null;
            if (!$item || self::branch($item) === null || ($previous !== null && $item['up'] !== $previous)) {
                return [];
            }
            $trail[$id] = $item;
            $previous = $id;
        }
        return $trail;
    }

    private static function resume(string $token, string $scope, string $key): ?int
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,512}$/D', $token)) {
            return null;
        }
        try {
            $raw = sodium_base642bin($token, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            $size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            $plain = sodium_crypto_secretbox_open(substr($raw, $size), substr($raw, 0, $size), $key);
            [$binding, $expiry, $id] = json_decode($plain, true, 4, JSON_THROW_ON_ERROR);
            return $binding === $scope && $expiry > time() && is_int($id) && $id > 0 ? $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function branch(array $page): ?string
    {
        $path = trim(parse_url($page['url'], PHP_URL_PATH), '/');
        if ($path === '') {
            return '@';
        }
        return strlen($path) <= 512 && preg_match(self::BRANCH, $path) ? $path : null;
    }

    private static function link(string $title, string $url): string
    {
        return '[' . EditorialHtml::label($title) . '](<' . $url . '>)';
    }
}
