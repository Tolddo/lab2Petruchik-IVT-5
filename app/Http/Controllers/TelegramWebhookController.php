<?php

namespace App\Http\Controllers;

use App\Services\ShopBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function __invoke(string $secret, Request $request, ShopBotService $bot): JsonResponse
    {
        abort_unless(hash_equals(config('telegram.webhook_secret'), $secret), 403);

        $bot->handle($request->all());

        return response()->json(['ok' => true]);
    }
}