<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "order_items".
 *
 * @property int $id
 * @property int|null $order_id
 * @property int|null $product_id
 * @property int|null $count
 *
 * @property Order $order
 * @property Product $product
 */
class OrderItem extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'order_items';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['order_id', 'product_id', 'count'], 'default', 'value' => null],
            [['order_id', 'product_id', 'count'], 'integer'],
            [['order_id'], 'exist', 'skipOnError' => true, 'targetClass' => Order::class, 'targetAttribute' => ['order_id' => 'id']],
            [['product_id'], 'exist', 'skipOnError' => true, 'targetClass' => Product::class, 'targetAttribute' => ['product_id' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'order_id' => 'Order ID',
            'product_id' => 'Product ID',
            'count' => 'Count',
        ];
    }

    /**
     * Gets query for [[Order]].
     */
    public function getOrder()
    {
        return $this->hasOne(Order::class, ['id' => 'order_id']);
    }

    /**
     * Gets query for [[Product]].
     */
    public function getProduct()
    {
        return $this->hasOne(Product::class, ['id' => 'product_id']);
    }

    /**
     * Резервирование товара со склада
     */
    public function reserveFromStock()
    {
        $this->updateStock(
            $this->product_id,
            $this->order->warehouse_id,
            -$this->count,
            StockMovement::TYPE_ORDER,
            $this->order_id
        );
    }

    /**
     * Возврат товара на склад
     */
    public function returnToStock()
    {
        $this->updateStock(
            $this->product_id,
            $this->order->warehouse_id,
            $this->count,
            StockMovement::TYPE_RETURN,
            $this->order_id
        );
    }

    /**
     * Проверка доступности товара
     */
    public function checkStockAvailability()
    {
        $stock = Stock::find()
            ->where([
                'product_id' => $this->product_id,
                'warehouse_id' => $this->order->warehouse_id
            ])
            ->one();

        return $stock && $stock->stock >= $this->count;
    }

    /**
     * Обновление остатков на складе
     */
    protected function updateStock($productId, $warehouseId, $quantity, $movementType, $relatedId = null)
    {
        $stock = Stock::find()
            ->where([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId
            ])
            ->one();

        if (!$stock) {
            $stock = new Stock([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'stock' => 0
            ]);
        }

        if (!$stock->updateStock($quantity, $movementType, $relatedId)) {
            throw new \Exception("Failed to update stock for product {$productId}");
        }
    }
}