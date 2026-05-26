<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramClient
{
    public function request(string $method, array $payload = []): mixed
    {
        $token = config('telegram.bot_token');

        if (!$token) {
            throw new RuntimeException('Telegram token is missing.');
        }

        $response = Http::asJson()
            ->timeout(60)
            ->post("https://api.telegram.org/bot{$token}/{$method}", $payload);

        return $this->decode($response, $method);
    }

    public function getUpdates(array $payload = []): array
    {
        return $this->request('getUpdates', $payload);
    }

    public function sendMessage(int|string $chatId, string $text, array $keyboard = []): array
    {
        $payload = [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ];

        if ($keyboard) {
            $payload['reply_markup'] = ['inline_keyboard' => $keyboard];
        }

        return $this->request('sendMessage', $payload);
    }

    public function editMessageText(int|string $chatId, int $messageId, string $text, array $keyboard = []): array
    {
        $payload = [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ];

        if ($keyboard) {
            $payload['reply_markup'] = ['inline_keyboard' => $keyboard];
        }

        return $this->request('editMessageText', $payload);
    }

    public function answerCallbackQuery(string $id, string $text = ''): array
    {
        return $this->request('answerCallbackQuery', [
            'callback_query_id' => $id,
            'text' => $text,
            'show_alert' => false,
        ]);
    }

    public function answerPreCheckoutQuery(string $id, bool $ok, string $error = ''): array
    {
        $payload = [
            'pre_checkout_query_id' => $id,
            'ok' => $ok,
        ];

        if (!$ok) {
            $payload['error_message'] = $error ?: 'Оплата временно недоступна.';
        }

        return $this->request('answerPreCheckoutQuery', $payload);
    }

    public function sendInvoice(int|string $chatId, array $payload): array
    {
        return $this->request('sendInvoice', array_merge([
            'chat_id' => $chatId,
            'need_email' => false,
            'need_phone_number' => false,
        ], $payload));
    }

    public function answerInlineQuery(string $id, array $results): array
    {
        return $this->request('answerInlineQuery', [
            'inline_query_id' => $id,
            'results' => $results,
            'cache_time' => 1,
            'is_personal' => true,
        ]);
    }

    private function decode(Response $response, string $method): mixed
    {
        $data = $response->json();

        if (!is_array($data) || !($data['ok'] ?? false)) {
            $description = is_array($data) ? ($data['description'] ?? 'unknown error') : $response->body();
            throw new RuntimeException("Telegram {$method} failed: {$description}");
        }

        return $data['result'] ?? [];
    }
}
