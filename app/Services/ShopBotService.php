<?php

namespace App\Services;

use App\Models\BotVisit;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\TelegramUser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class ShopBotService
{
    public function __construct(private readonly TelegramClient $telegram)
    {
    }

    public function handle(array $update): void
    {
        if (isset($update['inline_query'])) {
            $this->handleInlineQuery($update['inline_query']);
            return;
        }

        if (isset($update['pre_checkout_query'])) {
            $this->handlePreCheckout($update['pre_checkout_query']);
            return;
        }

        if (isset($update['message']['successful_payment'])) {
            $user = $this->syncUser($update['message']['from'], $update['message']['chat']['id']);
            $this->handleSuccessfulPayment($user, $update['message']['successful_payment']);
            return;
        }

        if (isset($update['callback_query'])) {
            $this->handleCallback($update['callback_query']);
            return;
        }

        if (isset($update['message'])) {
            $this->handleMessage($update['message']);
        }
    }

    private function handleMessage(array $message): void
    {
        $user = $this->syncUser($message['from'], $message['chat']['id']);
        $text = trim($message['text'] ?? '');

        if ($text === '/start' || $text === '') {
            $this->sendMenu($user, $this->mainText($user), $this->mainKeyboard($user), 'main');
            return;
        }

        if ($text === '/help') {
            $this->sendMenu($user, $this->helpText(), $this->backKeyboard(), 'help');
            return;
        }

        if ($text === '/admin') {
            $this->sendMenu($user, $this->adminText($user), $this->adminKeyboard($user), 'admin');
            return;
        }

        $this->sendMenu($user, 'Команда не распознана. Выберите действие из меню.', $this->mainKeyboard($user), 'main');
    }

    private function handleCallback(array $callback): void
    {
        $user = $this->syncUser($callback['from'], $callback['message']['chat']['id']);
        $data = $callback['data'] ?? 'menu:main';
        $messageId = $callback['message']['message_id'];

        try {
            $this->telegram->answerCallbackQuery($callback['id']);
        } catch (\Throwable) {
        }

        if ($data === 'menu:main') {
            $this->editMenu($user, $messageId, $this->mainText($user), $this->mainKeyboard($user), 'main');
            return;
        }

        if ($data === 'help') {
            $this->editMenu($user, $messageId, $this->helpText(), $this->backKeyboard(), 'help');
            return;
        }

        if (str_starts_with($data, 'catalog:')) {
            $page = (int) Str::after($data, 'catalog:');
            $this->showCategories($user, $messageId, max(1, $page));
            return;
        }

        if (str_starts_with($data, 'category:')) {
            [, $categoryId, $page] = array_pad(explode(':', $data), 3, 1);
            $this->showProducts($user, $messageId, (int) $categoryId, max(1, (int) $page));
            return;
        }

        if (str_starts_with($data, 'product:')) {
            $this->showProduct($user, $messageId, (int) Str::after($data, 'product:'));
            return;
        }

        if (str_starts_with($data, 'cart:add:')) {
            $this->addToCart($user, (int) Str::after($data, 'cart:add:'));
            $this->editMenu($user, $messageId, 'Товар добавлен в корзину.', $this->cartKeyboard(), 'cart');
            return;
        }

        if ($data === 'cart') {
            $this->showCart($user, $messageId);
            return;
        }

        if (str_starts_with($data, 'cart:inc:') || str_starts_with($data, 'cart:dec:') || str_starts_with($data, 'cart:remove:')) {
            $this->changeCart($user, $data);
            $this->showCart($user, $messageId);
            return;
        }

        if ($data === 'checkout') {
            $this->checkout($user, $messageId);
            return;
        }

        if (str_starts_with($data, 'pay:demo:')) {
            $this->payDemo($user, $messageId, (int) Str::after($data, 'pay:demo:'));
            return;
        }

        if (str_starts_with($data, 'orders:')) {
            $this->showOrders($user, $messageId, max(1, (int) Str::after($data, 'orders:')));
            return;
        }

        if ($data === 'admin') {
            $this->editMenu($user, $messageId, $this->adminText($user), $this->adminKeyboard($user), 'admin');
            return;
        }

        if (str_starts_with($data, 'admin:')) {
            $this->handleAdmin($user, $messageId, $data);
        }
    }

    private function showCategories(TelegramUser $user, int $messageId, int $page): void
    {
        $query = Category::where('is_active', true)->orderBy('sort_order')->orderBy('name');
        $categories = $query->forPage($page, 5)->get();
        $total = $query->count();
        $pages = max(1, (int) ceil($total / 5));
        $keyboard = [];

        foreach ($categories as $category) {
            $keyboard[] = [[
                'text' => $category->name,
                'callback_data' => "category:{$category->id}:1",
            ]];
        }

        $nav = [];
        if ($page > 1) {
            $nav[] = ['text' => '←', 'callback_data' => 'catalog:' . ($page - 1)];
        }
        if ($page < $pages) {
            $nav[] = ['text' => '→', 'callback_data' => 'catalog:' . ($page + 1)];
        }
        if ($nav) {
            $keyboard[] = $nav;
        }

        $keyboard[] = [
            ['text' => 'Корзина', 'callback_data' => 'cart'],
            ['text' => 'Назад', 'callback_data' => 'menu:main'],
        ];

        $this->editMenu($user, $messageId, "Каталог\nСтраница {$page} из {$pages}.", $keyboard, 'catalog');
    }

    private function showProducts(TelegramUser $user, int $messageId, int $categoryId, int $page): void
    {
        $category = Category::find($categoryId);

        if (!$category) {
            $this->editMenu($user, $messageId, 'Категория не найдена.', $this->backKeyboard(), 'catalog');
            return;
        }

        $query = Product::where('category_id', $category->id)->where('is_active', true)->orderBy('name');
        $products = $query->forPage($page, 5)->get();
        $total = $query->count();
        $pages = max(1, (int) ceil($total / 5));
        $keyboard = [];

        foreach ($products as $product) {
            $keyboard[] = [[
                'text' => $product->name . ' - ' . $this->money($product->price),
                'callback_data' => "product:{$product->id}",
            ]];
        }

        $nav = [];
        if ($page > 1) {
            $nav[] = ['text' => '←', 'callback_data' => "category:{$category->id}:" . ($page - 1)];
        }
        if ($page < $pages) {
            $nav[] = ['text' => '→', 'callback_data' => "category:{$category->id}:" . ($page + 1)];
        }
        if ($nav) {
            $keyboard[] = $nav;
        }

        $keyboard[] = [
            ['text' => 'Категории', 'callback_data' => 'catalog:1'],
            ['text' => 'Корзина', 'callback_data' => 'cart'],
        ];

        $text = "Категория: <b>{$this->e($category->name)}</b>\nСтраница {$page} из {$pages}.";
        $this->editMenu($user, $messageId, $text, $keyboard, 'products');
    }

    private function showProduct(TelegramUser $user, int $messageId, int $productId): void
    {
        $product = Product::with('category')->find($productId);

        if (!$product) {
            $this->editMenu($user, $messageId, 'Товар не найден.', $this->backKeyboard(), 'catalog');
            return;
        }

        $text = "<b>{$this->e($product->name)}</b>\n"
            . "Категория: {$this->e($product->category->name)}\n"
            . "Цена: {$this->money($product->price)}\n"
            . "На складе: {$product->stock}\n\n"
            . $this->e($product->description ?: 'Описание отсутствует.');

        $keyboard = [
            [
                ['text' => 'В корзину', 'callback_data' => "cart:add:{$product->id}"],
                ['text' => 'Поделиться', 'switch_inline_query' => "product_{$product->id}"],
            ],
            [
                ['text' => 'Назад', 'callback_data' => "category:{$product->category_id}:1"],
                ['text' => 'Корзина', 'callback_data' => 'cart'],
            ],
        ];

        $this->editMenu($user, $messageId, $text, $keyboard, 'product');
    }

    private function showCart(TelegramUser $user, int $messageId): void
    {
        $items = $user->cartItems()->with('product')->get();

        if ($items->isEmpty()) {
            $this->editMenu($user, $messageId, 'Корзина пустая.', [
                [['text' => 'Каталог', 'callback_data' => 'catalog:1']],
                [['text' => 'Главное меню', 'callback_data' => 'menu:main']],
            ], 'cart');
            return;
        }

        $total = 0;
        $lines = ["<b>Корзина</b>"];
        $keyboard = [];

        foreach ($items as $item) {
            $sum = $item->quantity * (float) $item->product->price;
            $total += $sum;
            $lines[] = "{$this->e($item->product->name)} x {$item->quantity} = {$this->money($sum)}";
            $keyboard[] = [
                ['text' => 'Уменьшить', 'callback_data' => "cart:dec:{$item->id}"],
                ['text' => 'Увеличить', 'callback_data' => "cart:inc:{$item->id}"],
                ['text' => 'Удалить', 'callback_data' => "cart:remove:{$item->id}"],
            ];
        }

        $lines[] = "\nИтого к оплате: <b>{$this->money($total)}</b>";
        $keyboard[] = [
            ['text' => 'Оформить заказ', 'callback_data' => 'checkout'],
            ['text' => 'Каталог', 'callback_data' => 'catalog:1'],
        ];
        $keyboard[] = [['text' => 'Главное меню', 'callback_data' => 'menu:main']];

        $this->editMenu($user, $messageId, implode("\n", $lines), $keyboard, 'cart');
    }

    private function checkout(TelegramUser $user, int $messageId): void
    {
        $items = $user->cartItems()->with('product')->get();

        if ($items->isEmpty()) {
            $this->showCart($user, $messageId);
            return;
        }

        $order = DB::transaction(function () use ($user, $items) {
            $total = $items->sum(fn (CartItem $item) => $item->quantity * (float) $item->product->price);
            $order = Order::create([
                'telegram_user_id' => $user->id,
                'status' => 'new',
                'payment_status' => 'pending',
                'total_amount' => $total,
            ]);

            foreach ($items as $item) {
                $order->items()->create([
                    'product_id' => $item->product_id,
                    'product_name' => $item->product->name,
                    'price' => $item->product->price,
                    'quantity' => $item->quantity,
                    'total' => $item->quantity * (float) $item->product->price,
                ]);
            }

            $order->payment()->create([
                'provider' => 'telegram',
                'currency' => config('telegram.payment_currency', 'XTR'),
                'amount' => $this->starsAmount($total),
                'status' => 'pending',
            ]);

            return $order;
        });

        $this->editMenu($user, $messageId, "Заказ №{$order->id} создан. Сейчас будет отправлен счет Telegram.", [
            [['text' => 'Корзина', 'callback_data' => 'cart']],
        ], 'checkout');

        try {
            $this->sendInvoice($user, $order);
        } catch (\Throwable) {
            $this->editMenu($user, $messageId, "Заказ №{$order->id} создан.\nДля демонстрации можно подтвердить оплату вручную.", [
                [['text' => 'Демо-оплата', 'callback_data' => "pay:demo:{$order->id}"]],
                [['text' => 'Главное меню', 'callback_data' => 'menu:main']],
            ], 'checkout');
        }
    }

    private function sendInvoice(TelegramUser $user, Order $order): void
    {
        $currency = config('telegram.payment_currency', 'XTR');
        $providerToken = config('telegram.payment_provider_token', '');

        $payload = [
            'title' => "Заказ №{$order->id}",
            'description' => 'Оплата заказа интернет-магазина',
            'payload' => "order:{$order->id}",
            'provider_token' => $providerToken,
            'currency' => $currency,
            'prices' => [[
                'label' => 'Заказ',
                'amount' => $currency === 'XTR' ? $this->starsAmount((float) $order->total_amount) : (int) round((float) $order->total_amount * 100),
            ]],
        ];

        $this->telegram->sendInvoice($user->chat_id, $payload);
    }

    private function handlePreCheckout(array $query): void
    {
        $payload = $query['invoice_payload'] ?? '';
        $orderId = (int) Str::after($payload, 'order:');
        $order = Order::find($orderId);

        $this->telegram->answerPreCheckoutQuery(
            $query['id'],
            $order && $order->payment_status === 'pending',
            'Заказ не найден или уже оплачен.'
        );
    }

    private function handleSuccessfulPayment(TelegramUser $user, array $payment): void
    {
        $orderId = (int) Str::after($payment['invoice_payload'] ?? '', 'order:');
        $order = Order::with('items')->find($orderId);

        if (!$order) {
            return;
        }

        $this->markOrderPaid($order, [
            'telegram_payment_charge_id' => $payment['telegram_payment_charge_id'] ?? null,
            'provider_payment_charge_id' => $payment['provider_payment_charge_id'] ?? null,
            'payload' => $payment,
        ]);

        $user->cartItems()->delete();
        $this->sendAdminMail($order);
        $this->telegram->sendMessage($user->chat_id, "Оплата прошла успешно. Заказ №{$order->id} принят.", $this->mainKeyboard($user));
    }

    private function payDemo(TelegramUser $user, int $messageId, int $orderId): void
    {
        $order = Order::with('items')->where('telegram_user_id', $user->id)->find($orderId);

        if (!$order) {
            $this->editMenu($user, $messageId, 'Заказ не найден.', $this->backKeyboard(), 'orders');
            return;
        }

        $this->markOrderPaid($order, ['payload' => ['demo' => true]]);
        $user->cartItems()->delete();
        $this->sendAdminMail($order);

        $this->editMenu($user, $messageId, "Демо-оплата выполнена. Заказ №{$order->id} принят.", $this->mainKeyboard($user), 'main');
    }

    private function showOrders(TelegramUser $user, int $messageId, int $page): void
    {
        $query = $user->orders()->latest();
        $orders = $query->forPage($page, 5)->get();
        $total = $query->count();
        $pages = max(1, (int) ceil($total / 5));

        if ($orders->isEmpty()) {
            $this->editMenu($user, $messageId, 'Заказов пока нет.', $this->backKeyboard(), 'orders');
            return;
        }

        $lines = ["<b>Мои заказы</b>"];
        foreach ($orders as $order) {
            $lines[] = "№{$order->id}: {$order->status}, оплата {$order->payment_status}, {$this->money($order->total_amount)}";
        }

        $keyboard = [];
        $nav = [];
        if ($page > 1) {
            $nav[] = ['text' => '←', 'callback_data' => 'orders:' . ($page - 1)];
        }
        if ($page < $pages) {
            $nav[] = ['text' => '→', 'callback_data' => 'orders:' . ($page + 1)];
        }
        if ($nav) {
            $keyboard[] = $nav;
        }
        $keyboard[] = [['text' => 'Главное меню', 'callback_data' => 'menu:main']];

        $this->editMenu($user, $messageId, implode("\n", $lines), $keyboard, 'orders');
    }

    private function handleAdmin(TelegramUser $user, int $messageId, string $data): void
    {
        if (!$user->is_admin) {
            $this->editMenu($user, $messageId, 'Нет доступа к административной панели.', $this->backKeyboard(), 'admin');
            return;
        }

        if (str_starts_with($data, 'admin:products:')) {
            $this->adminProducts($user, $messageId, max(1, (int) Str::after($data, 'admin:products:')));
            return;
        }

        if (str_starts_with($data, 'admin:categories:')) {
            $this->adminCategories($user, $messageId, max(1, (int) Str::after($data, 'admin:categories:')));
            return;
        }

        if ($data === 'admin:add-product') {
            $category = Category::first();
            Product::create([
                'category_id' => $category->id,
                'name' => 'Новый товар ' . random_int(10, 99),
                'description' => 'Тестовый товар, созданный из админ-панели бота.',
                'price' => 1000,
                'stock' => 1,
                'is_active' => true,
            ]);
            $this->adminProducts($user, $messageId, 1);
            return;
        }

        if (str_starts_with($data, 'admin:toggle-product:')) {
            $product = Product::find((int) Str::after($data, 'admin:toggle-product:'));
            if ($product) {
                $product->update(['is_active' => !$product->is_active]);
            }
            $this->adminProducts($user, $messageId, 1);
            return;
        }

        if (str_starts_with($data, 'admin:delete-product:')) {
            Product::whereKey((int) Str::after($data, 'admin:delete-product:'))->delete();
            $this->adminProducts($user, $messageId, 1);
            return;
        }

        if ($data === 'admin:add-category') {
            Category::create([
                'name' => 'Категория ' . random_int(10, 99),
                'description' => 'Создано из бота',
                'is_active' => true,
                'sort_order' => 100,
            ]);
            $this->adminCategories($user, $messageId, 1);
            return;
        }

        if (str_starts_with($data, 'admin:toggle-category:')) {
            $category = Category::find((int) Str::after($data, 'admin:toggle-category:'));
            if ($category) {
                $category->update(['is_active' => !$category->is_active]);
            }
            $this->adminCategories($user, $messageId, 1);
            return;
        }

        if (str_starts_with($data, 'admin:delete-category:')) {
            Category::whereKey((int) Str::after($data, 'admin:delete-category:'))->delete();
            $this->adminCategories($user, $messageId, 1);
            return;
        }

        if ($data === 'admin:stats') {
            $this->adminStats($user, $messageId);
        }
    }

    private function adminProducts(TelegramUser $user, int $messageId, int $page): void
    {
        $query = Product::with('category')->orderByDesc('id');
        $products = $query->forPage($page, 5)->get();
        $total = $query->count();
        $pages = max(1, (int) ceil($total / 5));
        $lines = ["<b>Админ-панель: товары</b>", "Страница {$page} из {$pages}"];
        $keyboard = [];

        foreach ($products as $product) {
            $lines[] = "#{$product->id} {$this->e($product->name)} ({$this->money($product->price)})";
            $keyboard[] = [
                ['text' => $product->is_active ? 'Скрыть ' . $product->id : 'Показать ' . $product->id, 'callback_data' => "admin:toggle-product:{$product->id}"],
                ['text' => 'Удалить ' . $product->id, 'callback_data' => "admin:delete-product:{$product->id}"],
            ];
        }

        $nav = [];
        if ($page > 1) {
            $nav[] = ['text' => '←', 'callback_data' => 'admin:products:' . ($page - 1)];
        }
        if ($page < $pages) {
            $nav[] = ['text' => '→', 'callback_data' => 'admin:products:' . ($page + 1)];
        }
        if ($nav) {
            $keyboard[] = $nav;
        }

        $keyboard[] = [['text' => 'Добавить товар', 'callback_data' => 'admin:add-product']];
        $keyboard[] = [['text' => 'Админ-меню', 'callback_data' => 'admin']];

        $this->editMenu($user, $messageId, implode("\n", $lines), $keyboard, 'admin_products');
    }

    private function adminCategories(TelegramUser $user, int $messageId, int $page): void
    {
        $query = Category::orderByDesc('id');
        $categories = $query->forPage($page, 5)->get();
        $total = $query->count();
        $pages = max(1, (int) ceil($total / 5));
        $lines = ["<b>Админ-панель: категории</b>", "Страница {$page} из {$pages}"];
        $keyboard = [];

        foreach ($categories as $category) {
            $lines[] = "#{$category->id} {$this->e($category->name)}";
            $keyboard[] = [
                ['text' => $category->is_active ? 'Скрыть ' . $category->id : 'Показать ' . $category->id, 'callback_data' => "admin:toggle-category:{$category->id}"],
                ['text' => 'Удалить ' . $category->id, 'callback_data' => "admin:delete-category:{$category->id}"],
            ];
        }

        $nav = [];
        if ($page > 1) {
            $nav[] = ['text' => '←', 'callback_data' => 'admin:categories:' . ($page - 1)];
        }
        if ($page < $pages) {
            $nav[] = ['text' => '→', 'callback_data' => 'admin:categories:' . ($page + 1)];
        }
        if ($nav) {
            $keyboard[] = $nav;
        }

        $keyboard[] = [['text' => 'Добавить категорию', 'callback_data' => 'admin:add-category']];
        $keyboard[] = [['text' => 'Админ-меню', 'callback_data' => 'admin']];

        $this->editMenu($user, $messageId, implode("\n", $lines), $keyboard, 'admin_categories');
    }

    private function adminStats(TelegramUser $user, int $messageId): void
    {
        $today = Carbon::today();
        $visitsToday = BotVisit::where('visited_at', '>=', $today)->distinct('telegram_user_id')->count('telegram_user_id');
        $visitsAll = BotVisit::distinct('telegram_user_id')->count('telegram_user_id');
        $soldToday = Order::where('paid_at', '>=', $today)->count();
        $soldAll = Order::whereNotNull('paid_at')->count();
        $profitToday = (float) Order::where('paid_at', '>=', $today)->sum('total_amount');
        $profitAll = (float) Order::whereNotNull('paid_at')->sum('total_amount');
        $starsToday = $this->starsAmount($profitToday);
        $starsAll = $this->starsAmount($profitAll);

        $text = "<b>Статистика</b>
"
            . "Посетителей за день: {$visitsToday}
"
            . "Посетителей всего: {$visitsAll}
"
            . "Проданных заказов за день: {$soldToday}
"
            . "Проданных заказов всего: {$soldAll}
"
            . "Прибыль за день: {$starsToday} ⭐ ({$this->money($profitToday)})
"
            . "Прибыль всего: {$starsAll} ⭐ ({$this->money($profitAll)})";

        $this->editMenu($user, $messageId, $text, [[['text' => 'Админ-меню', 'callback_data' => 'admin']]], 'admin_stats');
    }

    private function handleInlineQuery(array $query): void
    {
        $text = trim($query['query'] ?? '');
        $products = Product::where('is_active', true)
            ->when(str_starts_with($text, 'product_'), fn ($q) => $q->whereKey((int) Str::after($text, 'product_')))
            ->when($text && !str_starts_with($text, 'product_'), fn ($q) => $q->where('name', 'like', "%{$text}%"))
            ->limit(10)
            ->get();

        $results = $products->map(function (Product $product) {
            return [
                'type' => 'article',
                'id' => (string) $product->id,
                'title' => $product->name,
                'description' => $this->money($product->price),
                'input_message_content' => [
                    'message_text' => "<b>{$this->e($product->name)}</b>\nЦена: {$this->money($product->price)}\nОткройте бота, чтобы добавить товар в корзину.",
                    'parse_mode' => 'HTML',
                ],
            ];
        })->values()->all();

        $this->telegram->answerInlineQuery($query['id'], $results);
    }

    private function syncUser(array $from, int|string $chatId): TelegramUser
    {
        $adminIds = config('telegram.admin_ids', []);
        $hasAdmin = TelegramUser::where('is_admin', true)->exists();
        $isAdmin = in_array((string) $from['id'], $adminIds, true) || (!$hasAdmin && empty($adminIds));

        $user = TelegramUser::firstOrNew(['telegram_id' => $from['id']]);
        $user->chat_id = $chatId;
        $user->username = $from['username'] ?? null;
        $user->first_name = $from['first_name'] ?? null;
        $user->last_name = $from['last_name'] ?? null;
        $user->last_seen_at = now();

        if ($isAdmin || $user->is_admin) {
            $user->is_admin = true;
        }

        $user->save();

        $user->session()->firstOrCreate([], ['node' => 'main']);
        BotVisit::create([
            'telegram_user_id' => $user->id,
            'action' => 'update',
            'visited_at' => now(),
        ]);

        return $user->fresh();
    }

    private function sendMenu(TelegramUser $user, string $text, array $keyboard, string $node): void
    {
        $message = $this->telegram->sendMessage($user->chat_id, $text, $keyboard);
        $user->session()->updateOrCreate([], [
            'node' => $node,
            'last_message_id' => $message['message_id'] ?? null,
        ]);
    }

    private function editMenu(TelegramUser $user, int $messageId, string $text, array $keyboard, string $node): void
    {
        $this->telegram->editMessageText($user->chat_id, $messageId, $text, $keyboard);
        $user->session()->updateOrCreate([], [
            'node' => $node,
            'last_message_id' => $messageId,
        ]);
    }

    private function addToCart(TelegramUser $user, int $productId): void
    {
        $item = CartItem::firstOrCreate([
            'telegram_user_id' => $user->id,
            'product_id' => $productId,
        ], ['quantity' => 0]);

        $item->increment('quantity');
    }

    private function changeCart(TelegramUser $user, string $data): void
    {
        [$section, $action, $itemId] = explode(':', $data);
        $item = CartItem::where('telegram_user_id', $user->id)->find((int) $itemId);

        if (!$item) {
            return;
        }

        if ($action === 'inc') {
            $item->increment('quantity');
        }

        if ($action === 'dec') {
            $item->quantity <= 1 ? $item->delete() : $item->decrement('quantity');
        }

        if ($action === 'remove') {
            $item->delete();
        }
    }

    private function markOrderPaid(Order $order, array $data): void
    {
        $order->update([
            'status' => 'paid',
            'payment_status' => 'paid',
            'telegram_payment_charge_id' => $data['telegram_payment_charge_id'] ?? null,
            'provider_payment_charge_id' => $data['provider_payment_charge_id'] ?? null,
            'paid_at' => now(),
        ]);

        $order->payment()->update([
            'status' => 'paid',
            'payload' => $data['payload'] ?? [],
            'paid_at' => now(),
        ]);
    }

    private function sendAdminMail(Order $order): void
    {
        $order->load('telegramUser', 'items');
        $lines = [
            "Новый заказ №{$order->id}",
            "Пользователь: {$order->telegramUser->first_name} @{$order->telegramUser->username}",
            "Сумма: {$this->money($order->total_amount)}",
            '',
            'Товары:',
        ];

        foreach ($order->items as $item) {
            $lines[] = "{$item->product_name} x {$item->quantity} = {$this->money($item->total)}";
        }

        Mail::raw(implode("\n", $lines), function ($message) use ($order) {
            $message
                ->to(config('telegram.admin_email'))
                ->subject("Заказ №{$order->id}");
        });
    }

    private function mainText(TelegramUser $user): string
    {
        return "Добро пожаловать в <b>Lab2 PShop</b>.\nВыберите раздел магазина.";
    }

    private function helpText(): string
    {
        return "Помощь\n\n/catalog - открыть каталог\n/cart - корзина\n/orders - заказы\n/admin - админ-панель\n\nВ каталоге товары выводятся по 5 на страницу.";
    }

    private function adminText(TelegramUser $user): string
    {
        return $user->is_admin
            ? 'Административная панель магазина.'
            : 'Нет доступа. Первый пользователь бота автоматически получает роль администратора.';
    }

    private function mainKeyboard(TelegramUser $user): array
    {
        $keyboard = [
            [
                ['text' => 'Каталог', 'callback_data' => 'catalog:1'],
                ['text' => 'Корзина', 'callback_data' => 'cart'],
            ],
            [
                ['text' => 'Мои заказы', 'callback_data' => 'orders:1'],
                ['text' => 'Помощь', 'callback_data' => 'help'],
            ],
        ];

        if ($user->is_admin) {
            $keyboard[] = [['text' => 'Админ-панель', 'callback_data' => 'admin']];
        }

        return $keyboard;
    }

    private function adminKeyboard(TelegramUser $user): array
    {
        if (!$user->is_admin) {
            return [[['text' => 'Главное меню', 'callback_data' => 'menu:main']]];
        }

        return [
            [
                ['text' => 'Товары', 'callback_data' => 'admin:products:1'],
                ['text' => 'Категории', 'callback_data' => 'admin:categories:1'],
            ],
            [
                ['text' => 'Статистика', 'callback_data' => 'admin:stats'],
                ['text' => 'Главное меню', 'callback_data' => 'menu:main'],
            ],
        ];
    }

    private function backKeyboard(): array
    {
        return [[['text' => 'Главное меню', 'callback_data' => 'menu:main']]];
    }

    private function cartKeyboard(): array
    {
        return [
            [
                ['text' => 'Открыть корзину', 'callback_data' => 'cart'],
                ['text' => 'Каталог', 'callback_data' => 'catalog:1'],
            ],
        ];
    }

    private function money(float|string $value): string
    {
        return number_format((float) $value, 2, '.', ' ') . ' руб.';
    }

    private function starsAmount(float $rub): int
    {
        return max(1, (int) ceil($rub / 1000));
    }

    private function e(?string $text): string
    {
        return htmlspecialchars($text ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
