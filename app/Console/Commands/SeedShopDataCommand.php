<?php

namespace App\Console\Commands;

use App\Models\Category;
use Illuminate\Console\Command;

class SeedShopDataCommand extends Command
{
    protected $signature = 'shop:demo-data';

    protected $description = 'Create demo categories and products for Telegram shop';

    public function handle(): int
    {
        $data = [
            'Автомобили' => [
                ['BMW 320i', 'Седан бизнес-класса для города.', 4500, 4],
                ['Toyota Camry', 'Надежный седан для ежедневных поездок.', 3900, 5],
                ['Kia Rio', 'Экономичный автомобиль для аренды.', 2100, 7],
                ['Hyundai Tucson', 'Кроссовер для города и трассы.', 5200, 3],
                ['Volkswagen Polo', 'Компактный седан.', 2000, 6],
                ['Mercedes E200', 'Премиальный седан.', 7800, 2],
            ],
            'Автозапчасти' => [
                ['Масляный фильтр', 'Фильтр для бензиновых двигателей.', 650, 20],
                ['Тормозные колодки', 'Комплект передних колодок.', 2800, 12],
                ['Свечи зажигания', 'Комплект из 4 свечей.', 1500, 18],
                ['Аккумулятор 60Ah', 'Автомобильный аккумулятор.', 6200, 5],
                ['Воздушный фильтр', 'Фильтр салона и двигателя.', 900, 15],
                ['Моторное масло 5W-30', 'Канистра 4 литра.', 3400, 10],
            ],
            'Аксессуары' => [
                ['Видеорегистратор', 'Full HD регистратор.', 4500, 8],
                ['Держатель телефона', 'Магнитный держатель.', 700, 30],
                ['Автомобильный компрессор', 'Компрессор для шин.', 2600, 9],
                ['Набор инструментов', 'Комплект в кейсе.', 5200, 4],
                ['Коврики салона', 'Комплект резиновых ковриков.', 2500, 11],
            ],
        ];

        foreach ($data as $index => $products) {
            $category = Category::firstOrCreate([
                'name' => $index,
            ], [
                'description' => 'Раздел магазина',
                'is_active' => true,
                'sort_order' => Category::count() + 1,
            ]);

            foreach ($products as [$name, $description, $price, $stock]) {
                $category->products()->firstOrCreate([
                    'name' => $name,
                ], [
                    'description' => $description,
                    'price' => $price,
                    'stock' => $stock,
                    'is_active' => true,
                ]);
            }
        }

        $this->info('Demo shop data created.');

        return self::SUCCESS;
    }
}