<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "stock_movements".
 *
 * @property int $id
 * @property int $product_id
 * @property int $warehouse_id
 * @property int $quantity_change Изменение количества (положительное или отрицательное)
 * @property string $movement_type
 * @property int|null $related_id ID связанной сущности (заказа и т.д.)
 * @property string|null $created_at
 * @property int|null $user_id Кто выполнил изменение
 *
 * @property Product $product
 * @property Warehouse $warehouse
 */
class StockMovement extends \yii\db\ActiveRecord
{
    /**
     * ENUM field values
     */
    const TYPE_ORDER = 'order';
    const TYPE_MANUAL = 'manual';
    const TYPE_CORRECTION = 'correction';
    const TYPE_RETURN = 'return';

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'stock_movements';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['product_id', 'warehouse_id', 'quantity_change', 'movement_type'], 'required'],
            [['product_id', 'warehouse_id', 'related_id', 'user_id'], 'integer'],
            [['quantity_change'], 'integer'],
            [['movement_type'], 'in', 'range' => array_keys(self::getTypeLabels())],
            [['created_at'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'product_id' => 'Product ID',
            'warehouse_id' => 'Warehouse ID',
            'quantity_change' => 'Quantity Change',
            'movement_type' => 'Movement Type',
            'related_id' => 'Related ID',
            'created_at' => 'Created At',
            'user_id' => 'User ID',
        ];
    }

    public static function getTypeLabels()
    {
        return [
            self::TYPE_ORDER => 'Заказ',
            self::TYPE_MANUAL => 'Ручное изменение',
            self::TYPE_CORRECTION => 'Корректировка',
            self::TYPE_RETURN => 'Возврат',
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
     * column movement_type ENUM value labels
     * @return string[]
     */
    public static function optsMovementType()
    {
        return [
            self::TYPE_ORDER => 'order',
            self::TYPE_MANUAL => 'manual',
            self::TYPE_CORRECTION => 'correction',
            self::TYPE_RETURN => 'return',
        ];
    }

    /**
     * @return string
     */
    public function displayMovementType()
    {
        return self::optsMovementType()[$this->movement_type];
    }

    /**
     * @return bool
     */
    public function isMovementTypeOrder()
    {
        return $this->movement_type === self::TYPE_ORDER;
    }

    public function setMovementTypeToOrder()
    {
        $this->movement_type = self::TYPE_ORDER;
    }

    /**
     * @return bool
     */
    public function isMovementTypeManual()
    {
        return $this->movement_type === self::TYPE_MANUAL;
    }

    public function setMovementTypeToManual()
    {
        $this->movement_type = self::TYPE_MANUAL;
    }

    /**
     * @return bool
     */
    public function isMovementTypeCorrection()
    {
        return $this->movement_type === self::TYPE_CORRECTION;
    }

    public function setMovementTypeToCorrection()
    {
        $this->movement_type = self::TYPE_CORRECTION;
    }

    /**
     * @return bool
     */
    public function isMovementTypeReturn()
    {
        return $this->movement_type === self::TYPE_RETURN;
    }

    public function setMovementTypeToReturn()
    {
        $this->movement_type = self::TYPE_RETURN;
    }
}
