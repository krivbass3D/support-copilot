<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /support-copilot/widget.js: the chat widget, served from the package
 * so the host app needs no build step. Cached by the browser, revalidated
 * by ETag (the widget view adds ?v=<hash> to the URL anyway).
 */
class WidgetScriptController
{
    public function __invoke(Request $request): Response
    {
        $path = self::path();
        $etag = '"'.self::version().'"';

        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, ['ETag' => $etag]);
        }

        return response((string) file_get_contents($path), 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function path(): string
    {
        return __DIR__.'/../../resources/dist/widget.js';
    }

    public static function version(): string
    {
        return substr((string) hash_file('xxh128', self::path()), 0, 12);
    }
}
