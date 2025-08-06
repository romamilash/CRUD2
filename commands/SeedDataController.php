<?php

namespace app\commands;

use app\models\Order;
use app\models\OrderItem;
use yii\console\Controller;
use yii\console\ExitCode;
use app\models\Product;
use app\models\Warehouse;
use app\models\Stock;
use Faker\Factory;

class SeedDataController extends Controller
{
    /**
     * @return int
     * Заполнение справочников
     */
    public function actionIndex()
    {
        $faker = Factory::create('ru_RU');

        // 1. Создаем склады
        $this->seedWarehouses($faker);

        // 2. Создаем товары
        $this->seedProducts($faker);

        // 3. Создаем остатки на складах
        $this->seedStocks();

        $this->stdout("Тестовые данные успешно созданы!\n");
        return ExitCode::OK;
    }

    /**
     * @return int
     * Очистка справочников
     */
    public function actionClear()
    {
        Stock::deleteAll();
        OrderItem::deleteAll();
        Order::deleteAll();
        Product::deleteAll();
        Warehouse::deleteAll();

        $this->stdout("Все данные очищены!\n");
        return ExitCode::OK;
    }

    protected function seedWarehouses($faker)
    {
        $warehouses = [
            ['name' => 'Основной склад'],
            ['name' => 'Склад №2 (Холодильник)'],
            ['name' => 'Склад №3 (Акционный)'],
            ['name' => $faker->company],
            ['name' => $faker->company],
        ];

        foreach ($warehouses as $data) {
            $warehouse = new Warehouse($data);
            if (!$warehouse->save()) {
                $this->stderr("Ошибка создания склада: " . print_r($warehouse->errors, true) . "\n");
            }
        }

        $this->stdout("Создано " . count($warehouses) . " складов\n");
    }

    protected function seedProducts($faker)
    {
        $products = [
            ['name' => 'Ноутбук HP ProBook', 'price' => 899.99],
            ['name' => 'Смартфон Samsung Galaxy', 'price' => 699.99],
            ['name' => 'Наушники Sony WH-1000XM4', 'price' => 349.99],
            ['name' => 'Монитор Dell 27"', 'price' => 459.99],
            ['name' => 'Клавиатура Logitech MX Keys', 'price' => 129.99],
            ['name' => 'Мышь беспроводная', 'price' => 59.99],
            ['name' => 'Флешка 128GB', 'price' => 29.99],
            ['name' => 'Внешний HDD 1TB', 'price' => 79.99],
            ['name' => 'Роутер TP-Link Archer', 'price' => 119.99],
            ['name' => 'Кабель HDMI 2.0', 'price' => 19.99],
        ];

        // Добавляем 10 случайных товаров
        for ($i = 0; $i < 10; $i++) {
            $products[] = [
                'name' => $faker->sentence(3),
                'price' => $faker->randomFloat(2, 10, 1000)
            ];
        }

        foreach ($products as $data) {
            $product = new Product($data);
            if (!$product->save()) {
                $this->stderr("Ошибка создания товара: " . print_r($product->errors, true) . "\n");
            }
        }

        $this->stdout("Создано " . count($products) . " товаров\n");
    }

    protected function seedStocks()
    {
        $warehouses = Warehouse::find()->all();
        $products = Product::find()->all();

        if (empty($warehouses) || empty($products)) {
            $this->stderr("Нет складов или товаров для создания остатков\n");
            return;
        }

        $count = 0;
        foreach ($warehouses as $warehouse) {
            foreach ($products as $product) {
                // 70% вероятность что товар есть на складе
                if (rand(1, 100) <= 70) {
                    $stock = new Stock([
                        'product_id' => $product->id,
                        'warehouse_id' => $warehouse->id,
                        'stock' => rand(0, 100)
                    ]);

                    if ($stock->save()) {
                        $count++;
                    } else {
                        $this->stderr("Ошибка создания остатка: " . print_r($stock->errors, true) . "\n");
                    }
                }
            }
        }

        $this->stdout("Создано $count записей об остатках на складах\n");
    }
}