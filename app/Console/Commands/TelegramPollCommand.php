<?php

namespace App\Console\Commands;

use App\Services\ShopBotService;
use App\Services\TelegramClient;
use Illuminate\Console\Command;

class TelegramPollCommand extends Command
{
    protected $signature = 'bot:poll {--once : Process current updates and stop}';

    protected $description = 'Read Telegram updates with long polling';

    public function handle(TelegramClient $telegram, ShopBotService $bot): int
    {
        $offset = cache()->get('telegram_update_offset', 0);

        do {
            try {
                $updates = $telegram->getUpdates([
                    'offset' => $offset,
                    'timeout' => $this->option('once') ? 0 : 25,
                    'allowed_updates' => ['message', 'callback_query', 'inline_query', 'pre_checkout_query'],
                ]);
            } catch (\Throwable $exception) {
                $this->warn('Telegram did not answer in time, retrying...');
                sleep(1);
                continue;
            }

            foreach ($updates as $update) {
                $offset = $update['update_id'] + 1;
                cache()->put('telegram_update_offset', $offset, now()->addDay());
                try {
                    $bot->handle($update);
                    $this->line('Update ' . $update['update_id'] . ' processed');
                } catch (\Throwable $exception) {
                    $this->error('Update ' . $update['update_id'] . ' skipped: ' . $exception->getMessage());
                }
            }

            if ($this->option('once')) {
                break;
            }
        } while (true);

        return self::SUCCESS;
    }
}
