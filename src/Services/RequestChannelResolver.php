<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Larafire\Enums\RequestChannel;

final class RequestChannelResolver
{
    public const ATTRIBUTE_KEY = 'larafire.request_channel';

    /**
     * Resolve a channel name: web, mobile, api, or any custom value
     * sent via X-Client-Channel / configured channel keys.
     */
    public function detectName(Request $request): string
    {
        $attribute = $request->attributes->get(self::ATTRIBUTE_KEY);

        if ($attribute instanceof RequestChannel) {
            return $attribute->value;
        }

        if (is_string($attribute) && $attribute !== '') {
            return strtolower($attribute);
        }

        // The MCP endpoint is always its own channel; a header cannot move it elsewhere.
        if ($request->is(trim((string) config('firewall.api.prefix', 'api/firewall'), '/').'/mcp')) {
            return 'mcp';
        }

        $header = strtolower(trim((string) $request->header('X-Client-Channel', '')));

        if ($header !== '') {
            return $header;
        }

        if ($request->is('api') || $request->is('api/*')) {
            return RequestChannel::Api->value;
        }

        if ($request->is('mobile') || $request->is('mobile/*') || $request->is('api/mobile') || $request->is('api/mobile/*')) {
            return RequestChannel::Mobile->value;
        }

        if ($request->expectsJson() && ! $request->header('X-Livewire') && ! $request->header('X-Inertia')) {
            return RequestChannel::Api->value;
        }

        return RequestChannel::Web->value;
    }

    public function detect(Request $request): RequestChannel
    {
        return RequestChannel::tryFrom($this->detectName($request)) ?? RequestChannel::Web;
    }
}
