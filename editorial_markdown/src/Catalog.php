<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\User\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

defined('C5_EXECUTE') or die('Access Denied.');

final class Catalog
{
    public static function response(Request $request, int $status, string $body = '{}'): Response
    {
        return new Response($request->isMethod('HEAD') ? '' : $body, $status, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Length' => (string) strlen($body),
        ] + match ($status) {
            405 => ['Allow' => 'GET, HEAD'],
            503 => ['Retry-After' => '5'],
            default => [],
        });
    }

    public function respond(Request $request, ?array $direct = null, bool $text = false): Response
    {
        $site = app('site')->getDefault();
        $origin = rtrim($site->getSiteCanonicalURL(), '/');
        $route = $direct ? DirectCatalog::route($text ? DirectCatalog::INDEX : DirectCatalog::PATH) : $request->getPathInfo();
        $front = $direct && in_array($request->getPathInfo(), ['/', DirectCatalog::ENTRY], true);
        $expected = $front ? '/index.php' . rtrim($request->getPathInfo(), '/') : $route;
        $nextBase = $origin . $route . (str_contains($route, '?') ? '&' : '?');
        $rawQuery = (string) $request->server->get('QUERY_STRING');
        if (!app('config/database')->get('editorial_markdown::pilot.enabled', false)
            || (!$direct && !app('config/database')->get('editorial_markdown::delivery.incremental', false))
            || app(User::class)->isRegistered() || $request->headers->has('Authorization')
            || $request->getSchemeAndHttpHost() !== $origin
            || explode('?', $request->getRequestUri(), 2)[0] !== $expected) {
            return self::response($request, 404);
        }
        if (!in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return self::response($request, 405);
        }
        $search = str_ends_with($route, '/search');
        if ($front) {
            $rawQuery = substr($rawQuery, strlen($text ? 'editorial_markdown=index' : 'editorial_markdown=pages'));
            if ($rawQuery !== '' && !preg_match('/^&(?:limit|cursor)=[a-zA-Z0-9_-]+(?:&(?:limit|cursor)=[a-zA-Z0-9_-]+)?$/D', $rawQuery)) {
                return self::response($request, 400);
            }
            $rawQuery = substr($rawQuery, 1);
        }
        $params = $this->parameters($rawQuery, $search);
        if ($params === null || ($direct && ($params['limit'] > 25 || isset($params['parent']) || isset($params['type'])))) {
            return self::response($request, 400);
        }
        $secret = $direct ? ($direct['catalog_key'] ?? null) : app('config')->get('editorial_markdown_discovery.key');
        if (!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/D', $secret) || !extension_loaded('sodium')) {
            return self::response($request, 503);
        }
        $cursor = $params['cursor'] ?? null;
        unset($params['cursor']);
        $binding = hash('sha256', json_encode([1, $site->getSiteID(), $origin, $route, $params], JSON_THROW_ON_ERROR));
        $key = hex2bin($secret);
        $variant = SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING;
        $after = 0;
        if ($cursor !== null) {
            try {
                $raw = sodium_base642bin($cursor, $variant);
                $plain = sodium_crypto_secretbox_open(substr($raw, 24), substr($raw, 0, 24), $key);
                [$scope, $expiry, $after] = json_decode($plain, true, 4, JSON_THROW_ON_ERROR);
                if ($scope !== $binding || time() >= $expiry || !is_int($after) || $after < 1) {
                    return self::response($request, 400);
                }
            } catch (\Throwable) {
                return self::response($request, 400);
            }
        }
        [$items, $last, $more] = $direct
            ? DirectCatalog::scan($direct, $after, $params['limit'])
            : CatalogScan::scan($params, $after);
        if (!$direct && $items) {
            // Concrete caches permissions within a request. Validate independently after scanning.
            $fresh = GuestVerifier::recheck($params, $after, array_keys($items));
            foreach ($items as $id => $item) {
                if (($fresh[$id] ?? null) !== $item) {
                    unset($items[$id]);
                }
            }
        }
        $htmlOnly = !empty($direct['html_only']) || (!$direct && app('config/database')->get('editorial_markdown::pilot.html_only', false));
        $bytes = 0;
        $results = [];
        $continue = !$search && $more;
        foreach ($items as $id => $item) {
            if ($htmlOnly) {
                unset($item['markdown']);
            }
            $bytes += strlen(json_encode($item, JSON_THROW_ON_ERROR)) + 1;
            if (count($results) === $params['limit'] || $bytes > 65000) {
                $last = array_key_last($results);
                $continue = true;
                break;
            }
            $results[$id] = $item;
        }
        $next = null;
        if ($continue) {
            $nonce = random_bytes(24);
            $plain = json_encode([$binding, time() + 900, $last], JSON_THROW_ON_ERROR);
            $next = sodium_bin2base64($nonce . sodium_crypto_secretbox($plain, $nonce, $key), $variant);
        }
        $body = json_encode(['results' => array_values($results), 'next_cursor' => $next], JSON_THROW_ON_ERROR);
        if ($text) {
            $lines = ['# ' . EditorialHtml::label($site->getSiteName()), '', '## Pages', ''];
            foreach ($results as $item) {
                $lines[] = '- [' . EditorialHtml::label($item['title']) . '](<' . ($item['markdown'] ?? $item['url']) . '>)';
            }
            if ($next !== null) {
                $lines[] = '';
                $lines[] = '[Next pages](<' . $nextBase . 'limit=' . $params['limit'] . '&cursor=' . $next . '>)';
            }
            $body = implode("\n", $lines) . "\n";
        }
        if (strlen($body) > 65536) {
            return self::response($request, 503);
        }
        $response = self::response($request, 200, $body);
        if ($text) {
            $response->headers->set('Content-Type', 'text/plain; charset=utf-8');
        }
        if ($direct && $next !== null) {
            $response->headers->set('Link', '<' . $nextBase . 'limit=' . $params['limit'] . '&cursor=' . $next . '>; rel="next"');
        }
        return $response;
    }

    private function parameters(string $raw, bool $search): ?array
    {
        if (strlen($raw) > 4096 || preg_match('/%(?![0-9a-f]{2})/i', $raw)) {
            return null;
        }
        $params = [];
        foreach ($raw === '' ? [] : explode('&', $raw) as $pair) {
            [$key, $value] = explode('=', $pair, 2) + [1 => ''];
            if (!in_array($key, ['limit', 'cursor', 'type', $search ? 'q' : 'parent'], true) || isset($params[$key])) {
                return null;
            }
            $params[$key] = urldecode($value);
        }
        if (!preg_match('/^(?:[1-9]|[1-4][0-9]|50)$/D', $params['limit'] ?? '25')
            || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $params['type'] ?? 'page')
            || !preg_match('/^[1-9][0-9]{0,9}$/D', $params['parent'] ?? '1')) {
            return null;
        }
        if ($search) {
            $q = trim($params['q'] ?? '');
            if (!preg_match('/^[\pL\pN]+(?: [\pL\pN]+){0,7}$/uD', $q) || mb_strlen($q) < 2 || mb_strlen($q) > 120) {
                return null;
            }
            $params['q'] = $q;
        }
        $params['limit'] = (int) ($params['limit'] ?? 25);
        if (isset($params['parent'])) {
            $params['parent'] = (int) $params['parent'];
        }
        ksort($params);
        return $params;
    }
}
