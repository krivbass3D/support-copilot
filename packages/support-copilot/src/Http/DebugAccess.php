<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Debug data (retrieval, tool calls, raw model answer) is returned by the
 * HTTP endpoints only when "debug_output" is on AND the host app allows the
 * "support-copilot.debug" ability for the current user (e.g. admins).
 * APP_DEBUG alone never exposes it. Without a defined gate nobody gets it.
 */
final class DebugAccess
{
    public const ABILITY = 'support-copilot.debug';

    public static function allowed(Request $request): bool
    {
        if (! (bool) config('support-copilot.debug_output', false)) {
            return false;
        }

        return Gate::forUser($request->user())->allows(self::ABILITY);
    }
}
