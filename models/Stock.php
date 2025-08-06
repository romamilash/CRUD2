<?php

namespace app\models;

use Yii;
use yii\db\Exception;

/**
 * This is the model class for table "stocks".
 *
 * @property int $product_id
 * @property int $warehouse_id
 * @property int|null $stock
 *
 * @property Product $product
 * @property Warehouse $warehouse
 */
class Stock extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'stocks';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['stock'], 'default', 'value' => null],
            [['product_id', 'warehouse_id'], 'required'],
            [['product_id', 'warehouse_id', 'stock'], 'integer'],
            [['product_id', 'warehouse_id'], 'unique', 'targetAttribute' => ['product_id', 'warehouse_id']],
            [['product_id'], 'exist', 'skipOnError' => true, 'targetClass' => Products::class, 'targetAttribute' => ['product_id' => 'id']],
            [['warehouse_id'], 'exist', 'skipOnError' => true, 'targetClass' => Warehouses::class, 'targetAttribute' => ['warehouse_id' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'product_id' => 'Product ID',
            'warehouse_id' => 'Warehouse ID',
            'stock' => 'Stock',
        ];
    }

    /**
     * Gets query for [[Product]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getProduct()
    {
        return $this->hasOne(Product::class, ['id' => 'product_id']);
    }

    /**
     * Gets query for [[Warehouse]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getWarehouse()
    {
        return $this->hasOne(Warehouse::class, ['id' => 'warehouse_id']);
    }

    /**
     * @param $quantityChange
     * @param $movementType
     * @param $relatedId
     * @return bool
     * @throws Exception
     * Запись движений
     */
    public function updateStock($quantityChange, $movementType, $relatedId = null)
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $this->stock += $quantityChange;
            if ($this->stock < 0) {
                throw new \Exception('Недостаточно товара на складе');
            }

            if (!$this->save()) {
                throw new \Exception('Ошибка обновления остатка');
            }

            // Записываем движение
            $movement = new StockMovement([
                'product_id' => $this->product_id,
                'warehouse_id' => $this->warehouse_id,
                'quantity_change' => $quantityChange,
                'movement_type' => $movementType,
                'related_id' => $relatedId,
                'user_id' => Yii::$app->user->id ?? null,
            ]);

            if (!$movement->save()) {
                throw new \Exception('Ошибка сохранения движения: ' . json_encode($movement->errors));
            }

            $transaction->commit();
            return true;
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }
    }
}
