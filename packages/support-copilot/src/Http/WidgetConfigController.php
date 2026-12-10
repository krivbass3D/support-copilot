<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /support-copilot/widget/config?locale=de: the widget config for the
 * one-line embed (a script tag pointing at widget.js, no Blade component).
 * Same origin only (no CORS); not cached, it says whether the visitor is
 * signed in.
 */
class WidgetConfigController
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless((bool) config('support-copilot.widget.enabled', true), 404);

        $locale = $request->query('locale');

        return response()->json(WidgetConfig::make(is_string($locale) ? $locale : null), 200, [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
