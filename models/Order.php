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
     *
     * @return \yii\db\ActiveQuery
     */
    public function getItems()
    {
        return $this->hasMany(OrderItem::class, ['order_id' => 'id']);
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
}
