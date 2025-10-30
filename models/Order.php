<?php

namespace app\models;

use Yii;
use yii\db\ActiveQuery;

/**
 * This is the model class for table "orders".
 *
 * @property int $id
 * @property string|null $customer
 * @property string|null $created_at
 * @property string|null $completed_at
 * @property int|null $warehouse_id
 * @property string|null $status
 *
 * @property OrderItem[] $orderItems
 * @property Warehouse $warehouse
 */
class Order extends \yii\db\ActiveRecord
{
    const STATUS_ACTIVE = 'active';
    const STATUS_COMPLETED = 'completed';
    const STATUS_CANCELED = 'canceled';

    public $itemsData = [];

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'orders';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['customer', 'created_at', 'completed_at', 'warehouse_id', 'status'], 'default', 'value' => null],
            [['created_at', 'completed_at'], 'safe'],
            [['warehouse_id'], 'integer'],
            [['customer', 'status'], 'string', 'max' => 255],
            [['warehouse_id'], 'exist', 'skipOnError' => true, 'targetClass' => Warehouses::class, 'targetAttribute' => ['warehouse_id' => 'id']],
            [['itemsData'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'customer' => 'Customer',
            'created_at' => 'Created At',
            'completed_at' => 'Completed At',
            'warehouse_id' => 'Warehouse ID',
            'status' => 'Status',
        ];
    }

    /**
     * Gets query for [[OrderItems]].
     */
    public function getItems()
    {
        return $this->hasMany(OrderItem::class, ['order_id' => 'id']);
    }

    /**
     * Gets query for [[Warehouse]].
     */
    public function getWarehouse()
    {
        return $this->hasOne(Warehouse::class, ['id' => 'warehouse_id']);
    }

    /**
     * Создание заказа с позициями
     */
    public function createOrder($items)
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            if (!$this->save()) {
                throw new \Exception(json_encode($this->errors));
            }

            $this->processOrderItems($items, true);

            $transaction->commit();
            return true;
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /**
     * Обновление заказа
     */
    public function updateOrder($items)
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            throw new \Exception('Only active orders can be modified');
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            if (!$this->save()) {
                throw new \Exception(json_encode($this->errors));
            }

            $this->processExistingOrderItems($items);

            $transaction->commit();
            return true;
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /**
     * Завершение заказа
     */
    public function complete()
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            throw new \Exception('Только активные заказы могут быть завершены');
        }

        $this->status = self::STATUS_COMPLETED;
        $this->completed_at = date('Y-m-d H:i:s');

        if (!$this->save()) {
            throw new \Exception('Ошибка завершения заказа');
        }

        return true;
    }

    /**
     * Отмена заказа
     */
    public function cancel()
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            throw new \Exception('Only active orders can be canceled');
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $this->status = self::STATUS_CANCELED;

            if (!$this->save()) {
                throw new \Exception('Failed to cancel order');
            }

            // Возвращаем товары на склад
            foreach ($this->items as $item) {
                $item->returnToStock();
            }

            $transaction->commit();
            return true;
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /**
     * Возобновление заказа
     */
    public function resume()
    {
        if ($this->status !== self::STATUS_CANCELED) {
            throw new \Exception('Только отмененные заказы можно возобновить');
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            // Проверяем доступность товаров
            foreach ($this->items as $item) {
                if (!$item->checkStockAvailability()) {
                    throw new \Exception("Not enough stock for product {$item->product_id}");
                }
            }

            // Снова списываем товары
            foreach ($this->items as $item) {
                $item->reserveFromStock();
            }

            $this->status = self::STATUS_ACTIVE;

            if (!$this->save()) {
                throw new \Exception('Ошибка возобновления заказа');
            }

            $transaction->commit();
            return true;
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /**
     * Обработка позиций заказа
     */
    protected function processOrderItems($items, $reduceStock = true)
    {
        foreach ($items as $itemData) {
            $orderItem = new OrderItem([
                'order_id' => $this->id,
                'product_id' => $itemData['product_id'],
                'count' => $itemData['count']
            ]);

            if (!$orderItem->save()) {
                throw new \Exception(json_encode($orderItem->errors));
            }

            if ($reduceStock) {
                $orderItem->reserveFromStock();
            }
        }
    }

    /**
     * Обработка существующих позиций заказа
     */
    protected function processExistingOrderItems($newItems)
    {
        if (empty($newItems)) {
            throw new \Exception('Заказ должен содержать как минимум один продукт');
        }

        // Удаляем старые позиции и возвращаем товары
        foreach ($this->items as $existingItem) {
            $existingItem->returnToStock();
            $existingItem->delete();
        }

        // Добавляем новые позиции
        $this->processOrderItems($newItems, true);
    }

    /**
     * Проверка возможности создания/обновления заказа
     */
    public function validateStockAvailability()
    {
        foreach ($this->itemsData as $itemData) {
            $stock = Stock::find()
                ->where([
                    'product_id' => $itemData['product_id'],
                    'warehouse_id' => $this->warehouse_id
                ])
                ->one();

            if (!$stock || $stock->stock < $itemData['count']) {
                $this->addError('itemsData', "Not enough stock for product {$itemData['product_id']}");
                return false;
            }
        }
        return true;
    }

    /**
     * После загрузки данных
     */
    public function afterFind()
    {
        parent::afterFind();
        // Загружаем данные позиций для удобства
        $this->itemsData = array_map(function($item) {
            return [
                'product_id' => $item->product_id,
                'count' => $item->count
            ];
        }, $this->items);
    }
}
