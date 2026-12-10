<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Larafire\Enums\RequestChannel;

final class RequestChannelResolver
{
    public const ATTRIBUTE_KEY = 'larafire.request_channel';

    public function detect(Request $request): RequestChannel
    {
        $header = strtolower((string) $request->header('X-Client-Channel', ''));

        if ($header === RequestChannel::Mobile->value) {
            return RequestChannel::Mobile;
        }

        if ($header === RequestChannel::Api->value || $request->is('api') || $request->is('api/*')) {
            return RequestChannel::Api;
        }

        if ($request->expectsJson() && ! $request->header('X-Livewire') && ! $request->header('X-Inertia')) {
            return RequestChannel::Api;
        }

        return RequestChannel::Web;
    }
}
