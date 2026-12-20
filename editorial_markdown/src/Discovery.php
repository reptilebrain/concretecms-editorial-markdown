<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\User\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

defined('C5_EXECUTE') or die('Access Denied.');

final class Discovery
{
    public static function advertise(Request $request, Response $response, ExportStore $store, ?array $direct = null): void
    {
        // A reusable HTML response could keep advertising a withdrawn document.
        // Core stores the original HTML before this middleware runs. Full-page hits
        // bypass package loading, so only decorate the current private response.
        $headers = $response->headers;
        if (!$headers->hasCacheControlDirective('no-store')
            && (!$headers->hasCacheControlDirective('private')
                || $headers->getCacheControlDirective('no-cache') !== true
                || $headers->hasCacheControlDirective('public')
                || $headers->hasCacheControlDirective('s-maxage')
                || $headers->hasCacheControlDirective('stale-while-revalidate')
                || $headers->hasCacheControlDirective('stale-if-error'))) {
            return;
        }
        if (!$request->isMethod('GET') || $request->getQueryString() !== null
            || $request->headers->has('Authorization') || !$response->isOk()
            || ($response->headers->has('Content-Type') && !preg_match('~^text/html(?:;|$)~i', $response->headers->get('Content-Type')))
            || $response->headers->has('Content-Encoding') || $response->headers->has('Content-Disposition')
            || $response->headers->has('Link') || $response->headers->has('Age')
            || app(User::class)->isRegistered()) {
            return;
        }
        $origin = rtrim((string) app('site')->getDefault()->getSiteCanonicalURL(), '/');
        $path = $request->getPathInfo();
        $html = $response->getContent();
        if ($request->getSchemeAndHttpHost() !== $origin || ($request->getRequestUri() !== $path
                && (!$direct || $request->getRequestUri() !== '/index.php' . ($path === '/' ? '' : $path)))
            || !preg_match('~^/(?:[a-z0-9_-]+(?:/[a-z0-9_-]+)*)?$~D', $path)
            || $path === '/index' || !$html || stripos($html, 'text/markdown') !== false
            || !preg_match('~^\s*<!DOCTYPE html>\s*<html(?:\s[^>]*)?>\s*<head(?:\s[^>]*)?>~i', $html, $match, PREG_OFFSET_CAPTURE)) {
            return;
        }
        $export = $path === '/' ? '/index.md' : $path . '.md';
        if ($direct) {
            $available = app(DirectReader::class)->available($export, $direct);
            $export = DirectCatalog::route($export);
        } else {
            $available = app('config/database')->get('editorial_markdown::delivery.incremental', false)
                ? app(ExportReader::class)->available($export)
                : $store->read($export) !== null;
        }
        if (!$available) {
            return;
        }
        $offset = $match[0][1] + strlen($match[0][0]);
        $link = '<link rel="alternate" type="text/markdown" href="' . htmlspecialchars($origin . $export, ENT_QUOTES, 'UTF-8') . '">';
        $response->setContent(substr_replace($html, $link, $offset, 0));
        foreach (['Content-Length', 'ETag', 'Last-Modified'] as $header) {
            $response->headers->remove($header);
        }
    }
}
