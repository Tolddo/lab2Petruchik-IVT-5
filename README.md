# Лабораторная работа №2

Тема: «Разработка вопросно-ответных систем на основе API»

Платформа: Telegram Bot API.

Проект представляет собой Telegram-бота интернет-магазина `Lab2 PShop` на Laravel. Пользователь может открыть каталог, выбрать категорию, посмотреть товар, добавить его в корзину, оформить заказ и получить счет Telegram. Администратор может управлять магазином прямо из меню бота.

## Что реализовано

- Создание и настройка Telegram-бота через BotFather.
- Главное меню с inline-кнопками.
- Каталог товаров и категории.
- Пагинация по 5 товаров на странице.
- Карточка товара с ценой, остатком и описанием.
- Корзина с изменением количества товаров.
- Удаление товаров из корзины.
- Создание заказа.
- Отправка счета через Telegram Bot API.
- Оплата через Telegram Stars (`XTR`).
- Обработка `pre_checkout_query`.
- Обработка `successful_payment`.
- Inline-кнопка для отправки товара в другие диалоги.
- Обновление предыдущего меню через `editMessageText`.
- Отправка информации о заказе на почту администратора.
- Административная панель внутри Telegram-бота.
- CRUD по товарам и категориям.
- Статистика посещений, заказов и прибыли.
- Блок-схема переходов в `docs/flowchart.png`.
- Отчет и скриншоты работы в папке `docs`.

## Технологии

- PHP 8.3.
- Laravel 13.
- MySQL.
- Telegram Bot API.
- Composer.
- OpenServer.

## Структура проекта

```text
lab2Petruchik-IVT-5
├── app
│   ├── Console/Commands
│   │   ├── TelegramPollCommand.php
│   │   └── SeedShopDataCommand.php
│   ├── Http/Controllers
│   │   └── TelegramWebhookController.php
│   ├── Models
│   └── Services
│       ├── TelegramClient.php
│       └── ShopBotService.php
├── config
│   └── telegram.php
├── database
│   └── migrations
├── docs
│   ├── screenshots
│   ├── flowchart.png
│   └── отчет
├── routes
│   └── web.php
├── README.md
└── .gitignore
```

## Основные файлы

- `app/Services/TelegramClient.php` - клиент для запросов к Telegram Bot API.
- `app/Services/ShopBotService.php` - логика меню, каталога, корзины, заказов и админ-панели.
- `app/Console/Commands/TelegramPollCommand.php` - локальный запуск бота через long polling.
- `app/Console/Commands/SeedShopDataCommand.php` - заполнение магазина тестовыми данными.
- `app/Http/Controllers/TelegramWebhookController.php` - обработчик webhook.
- `config/telegram.php` - настройки Telegram-бота.
- `docs/flowchart.png` - блок-схема приложения.

## Таблицы базы данных

- `telegram_users` - пользователи бота.
- `categories` - категории товаров.
- `products` - товары.
- `cart_items` - корзина.
- `orders` - заказы.
- `order_items` - состав заказа.
- `payments` - платежи.
- `bot_sessions` - состояние текущего меню.
- `bot_visits` - статистика посещений.

## Настройка проекта

Перейти в папку проекта:

```powershell
cd I:\WEBProgr\lab2Petruchik-IVT-5
```

Установить зависимости:

```powershell
composer install
```

Создать файл окружения:

```powershell
copy .env.example .env
```

Сгенерировать ключ Laravel:

```powershell
php artisan key:generate
```

Создать базу данных:

```sql
CREATE DATABASE lab2_petruchik_ivt5 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

В файле `.env` указать подключение к MySQL:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=lab2_petruchik_ivt5
DB_USERNAME=root
DB_PASSWORD=
```

Также в `.env` нужно указать токен Telegram-бота:

```env
TELEGRAM_BOT_TOKEN=your_bot_token
TELEGRAM_WEBHOOK_SECRET=lab2-petruchik-secret
TELEGRAM_ADMIN_IDS=
SHOP_ADMIN_EMAIL=admin@example.com
```

Настоящий токен хранится только локально в `.env`. Файл `.env` не публикуется в GitHub.

Выполнить миграции:

```powershell
php artisan migrate
```

Заполнить магазин тестовыми данными:

```powershell
php artisan shop:demo-data
```

## Локальный запуск через long polling

Для локальной демонстрации используется команда:

```powershell
php artisan bot:poll
```

После запуска нужно открыть бота в Telegram и отправить:

```text
/start
```

Команда `bot:poll` работает постоянно и ожидает новые сообщения от Telegram. Остановить ее можно сочетанием:

```text
Ctrl + C
```

Для разовой проверки текущих обновлений:

```powershell
php artisan bot:poll --once
```

## Запуск через webhook

Запустить Laravel:

```powershell
php artisan serve
```

Создать внешний адрес через ngrok:

```powershell
ngrok http 8000
```

Установить webhook:

```text
https://api.telegram.org/botTOKEN/setWebhook?url=https://NGROK_DOMAIN/telegram/webhook/lab2-petruchik-secret
```

Вместо `TOKEN` подставляется токен бота, вместо `NGROK_DOMAIN` - адрес, который выдал ngrok.

## Inline-режим

Для работы кнопки «Поделиться» в BotFather нужно включить inline-режим:

```text
/setinline
```

После этого товаром можно поделиться через кнопку в карточке товара или через ввод имени бота:

```text
@lab2_p_shop_bot
```

## Оплата

Для оплаты используется метод Telegram Bot API `sendInvoice`.

В лабораторной работе применена валюта Telegram Stars:

```text
XTR
```

После оформления заказа бот отправляет счет, затем принимает `pre_checkout_query` и обрабатывает успешный платеж. В статистике прибыль отображается в звездах и в рублевом эквиваленте.

## Админ-панель

Административная панель находится внутри Telegram-бота.

Через нее можно:

- просматривать товары;
- добавлять тестовый товар;
- скрывать и показывать товары;
- удалять товары;
- просматривать категории;
- добавлять тестовую категорию;
- скрывать и показывать категории;
- удалять категории;
- смотреть статистику.

## Проверка

Запуск тестов:

```powershell
php artisan test
```

Проверка маршрутов:

```powershell
php artisan route:list
```

Проверка команды бота:

```powershell
php artisan bot:poll --once
```

## Материалы отчета

В папке `docs` находятся:

- `flowchart.png` - блок-схема приложения;
- `flowchart.mmd` - исходник блок-схемы;
- `screenshots` - скриншоты работы бота;
- `Отчет_Лабораторная_работа_2_Петручик_Вадим_ИВТ-5.docx` - отчет.

## Перед публикацией на GitHub

В репозиторий не должны попадать:

- `.env`;
- настоящий Telegram-токен;
- `database/database.sqlite`;
- `vendor`;
- `node_modules`;
- `storage/logs`;
- `.phpunit.result.cache`;
- файлы ключей и токенов.

Эти файлы закрыты через `.gitignore`.
