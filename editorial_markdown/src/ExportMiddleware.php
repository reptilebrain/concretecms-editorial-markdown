<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Http\Middleware\DelegateInterface;
use Concrete\Core\Http\Middleware\MiddlewareInterface;
use Concrete\Core\User\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

defined('C5_EXECUTE') or die('Access Denied.');

final class ExportMiddleware implements MiddlewareInterface
{
    public function __construct(private ArticleSource $source, private ExportStore $store) {}

    public function process(Request $request, DelegateInterface $frame)
    {
        $settings = $this->source->settings();
        $path = $request->getPathInfo();
        $direct = ($settings['delivery'] ?? '') === 'direct';
        $catalog = app('config/database')->get('editorial_markdown::delivery.catalog', true);
        $pages = empty($settings['html_only']);
        $index = $settings['text_index'] ?? !$direct;
        $query = (string) $request->server->get('QUERY_STRING');
        if (!$direct && $path === '/llms.txt' && ($settings['index_path'] ?? null) === DirectCatalog::INDEX
            && app('config/database')->get('editorial_markdown::delivery.tree_discovery', false)
            && app('config/database')->get('editorial_markdown::delivery.incremental', false)) {
            try {
                $origin = rtrim((string) app('site')->getDefault()->getSiteCanonicalURL(), '/');
                $this->source->checkCollision($path, $origin);
                $this->source->checkCollision(DirectCatalog::INDEX, $origin);
                $root = TreeIndex::rootUrl($origin, $settings);
                if (!$root || $request->getSchemeAndHttpHost() !== $origin || $request->getRequestUri() !== $path
                    || !in_array($request->getMethod(), ['GET', 'HEAD'], true)
                    || $request->headers->has('Authorization') || app(User::class)->isRegistered()) {
                    return Catalog::response($request, 404, '');
                }
                $body = "# Website index\n\n"
                    . "> Start with Browse by section. Use the breadcrumb links to go back up.\n"
                    . "> Follow Next pages exactly as given, even if a group is empty. Restart the section if a link expires.\n\n"
                    . TreeIndex::entry($root) . "\n"
                    . '- [Complete index](' . $origin . DirectCatalog::INDEX . "): All public pages.\n";
                $response = Catalog::response($request, 200, $body);
                $response->headers->set('Content-Type', 'text/plain; charset=utf-8');
                return $response;
            } catch (ExportCollision) {
                return $frame->next($request);
            } catch (\Throwable) {
                return Catalog::response($request, 503);
            }
        }
        $front = in_array($path, ['/', DirectCatalog::ENTRY], true) && $request->query->has('editorial_markdown');
        $pretty = ($direct || !empty($settings['front_catalog'])) && in_array($path, [DirectCatalog::INDEX, DirectCatalog::PATH], true)
            && DirectCatalog::route($path) === $path && ($direct || $path === DirectCatalog::PATH);
        if (($front && $path === DirectCatalog::ENTRY) || $pretty) {
            try {
                $this->source->checkRouteCollision($path, $request->getSchemeAndHttpHost());
            } catch (ExportCollision) {
                return $frame->next($request);
            } catch (\Throwable) {
                return Catalog::response($request, 503);
            }
        }
        if ($pretty || ($front && preg_match('/^editorial_markdown=(pages|index)(?:&|$)/D', $query, $route))) {
            $text = $pretty ? $path === DirectCatalog::INDEX : $route[1] === 'index';
            if ($text ? !$direct || !$index : !$catalog || (!$direct && empty($settings['front_catalog']))) {
                return $pretty ? $frame->next($request) : Catalog::response($request, 404);
            }
            try {
                return app(Catalog::class)->respond($request, $settings, $text);
            } catch (\Throwable) {
                return Catalog::response($request, 503);
            }
        }
        if ($direct) {
            if ($front) {
                if (!preg_match('~^editorial_markdown=((?:[a-z0-9_-]+/)*[a-z0-9_-]+\.md)$~D', $query, $match)) {
                    return new Response('', 404, ['Cache-Control' => 'no-store']);
                }
                $path = '/' . $match[1];
            }
        }
        $prefix = $catalog && !$direct && (str_ends_with($path, '/pages') || str_ends_with($path, '/search'))
            ? app('config')->get('editorial_markdown_discovery.prefix') : null;
        if (is_string($prefix) && preg_match('~^/(?:[a-z0-9_-]+/)*[a-z0-9_-]+$~D', $prefix)
            && in_array($path, [$prefix . '/pages', $prefix . '/search'], true)) {
            try {
                $this->source->checkRouteCollision($prefix, $request->getSchemeAndHttpHost());
                $this->source->checkRouteCollision($path, $request->getSchemeAndHttpHost());
                return app(Catalog::class)->respond($request);
            } catch (ExportCollision) {
                return $frame->next($request);
            } catch (\Throwable) {
                return Catalog::response($request, 503);
            }
        }
        $isExport = (!$direct && $index && $path === $settings['index_path'])
            || ($pages && ($direct ? preg_match('~^/(?:[a-z0-9_-]+/)*[a-z0-9_-]+\.md$~D', $path) : $this->source->exportSettings($path, $settings) !== null));
        if (!$pages && $front) {
            return new Response('', 404, ['Cache-Control' => 'no-store']);
        }
        if (!$isExport) {
            $response = $frame->next($request);
            if ($pages && !empty($settings['alternate'])) {
                try {
                    Discovery::advertise($request, $response, $this->store, $direct ? $settings : null);
                } catch (\Throwable) {
                    // Optional discovery must never interrupt regular HTML delivery.
                }
            }
            return $response;
        }
        $restricted = !in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || $request->headers->has('Authorization') || app(User::class)->isRegistered();
        if (!$direct && $index && $path === DirectCatalog::INDEX && $path === $settings['index_path']
            && str_starts_with($query, 'tree=') && DirectCatalog::route($path) === $path
            && app('config/database')->get('editorial_markdown::delivery.incremental', false)) {
            try {
                $this->source->checkCollision($path, $request->getSchemeAndHttpHost());
                if ($restricted || !$pages || empty($settings['enabled'])) {
                    return Catalog::response($request, 404, '');
                }
                return TreeIndex::respond($request, $settings, $query);
            } catch (ExportCollision) {
                return $frame->next($request);
            } catch (\Throwable) {
                return Catalog::response($request, 503);
            }
        }
        if (!$direct && ($restricted || $request->query->count())) {
            $response = $frame->next($request);
            $response->headers->set('Cache-Control', 'no-store');
            return $response;
        }
        try {
            $this->source->checkCollision($path, $request->getSchemeAndHttpHost());
            // Existing routes belong to Concrete, even for signed-in or tagged requests.
            if ($direct && ($restricted || (!$front && $query !== ''))) {
                return new Response('', 404, ['Cache-Control' => 'no-store']);
            }
            $body = $direct ? app(DirectReader::class)->render($path, $settings) : $this->store->read($path);
        } catch (IndexUnavailable $error) {
            app('log')->info('Editorial Markdown index temporarily unavailable: ' . $error->getMessage());
            return new Response('', 503, ['Cache-Control' => 'no-store', 'Retry-After' => '5']);
        } catch (ExportCollision $error) {
            app('log')->warning('Editorial Markdown URL collision: ' . $error->getMessage());
            return $frame->next($request);
        } catch (\Throwable $error) {
            app('log')->warning('Editorial Markdown withheld: ' . $error->getMessage());
            $body = null;
        }
        if ($body === null) {
            return new Response('', 404, ['Cache-Control' => 'no-store']);
        }
        $response = new Response($request->isMethod('HEAD') ? '' : $body, 200, [
            'Content-Type' => (!$direct && $path === $settings['index_path'] ? 'text/plain' : 'text/markdown') . '; charset=UTF-8',
            'Content-Length' => (string) strlen($body),
            'Cache-Control' => 'no-store',
        ]);
        if ($catalog && $direct && !empty($settings['catalog_key']) && extension_loaded('sodium')) {
            $origin = rtrim(app('site')->getDefault()->getSiteCanonicalURL(), '/');
            $response->headers->set('Link', '<' . $origin . DirectCatalog::route(DirectCatalog::PATH) . '>; rel="index"; type="application/json"');
        }
        return $response;
    }
}
