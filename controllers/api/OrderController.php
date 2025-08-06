<?php

namespace app\controllers\api;

use app\models\StockMovement;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Exception;
use yii\rest\ActiveController;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;
use yii\web\ServerErrorHttpException;
use app\models\Order;
use app\models\OrderItem;
use app\models\Stock;

class OrderController extends ActiveController
{
    public $modelClass = 'app\models\Order';

    public function actions()
    {
        $actions = parent::actions();

        // Переопределяем стандартные действия
        $actions['index']['prepareDataProvider'] = [$this, 'prepareDataProvider'];
        unset($actions['create'], $actions['update']);

        return $actions;
    }

    /**
     * @return ActiveDataProvider
     * Список заказов с фильтрацией и пагинацией
     */
    public function prepareDataProvider()
    {
        $query = Order::find()->with('items', 'warehouse');

        // Фильтрация по статусу
        if ($status = Yii::$app->request->get('status')) {
            $query->andWhere(['status' => $status]);
        }

        // Пагинация
        $pageSize = Yii::$app->request->get('per-page', 20);

        return new ActiveDataProvider([
            'query' => $query,
            'pagination' => ['pageSize' => $pageSize]
        ]);
    }

    /**
     * @return Order
     * @throws BadRequestHttpException
     * Создание заказа
     */
    public function actionCreate()
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $order = new Order();
            $order->load(Yii::$app->request->post(), '');

            if (!$order->save()) {
                throw new BadRequestHttpException(json_encode($order->errors));
            }

            $items = Yii::$app->request->post('items', []);
            foreach ($items as $item) {
                $orderItem = new OrderItem([
                    'order_id' => $order->id,
                    'product_id' => $item['product_id'],
                    'count' => $item['count']
                ]);

                if (!$orderItem->save()) {
                    throw new BadRequestHttpException(json_encode($orderItem->errors));
                }

                $this->updateStockForOrderItem(
                    $item['product_id'], // product_id из входных данных
                    $order->warehouse_id,
                    -$item['count'], // отрицательное значение для списания
                    StockMovement::TYPE_ORDER,
                    $order->id
                );
            }

            $transaction->commit();
            return $order;
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw new BadRequestHttpException($e->getMessage());
        }
    }

    /**
     * @param $id
     * @return Order
     * @throws BadRequestHttpException
     * Обновление заказа, без статуса
     */
    public function actionUpdate($id)
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $order = Order::findOne($id);

            if (!$order) {
                throw new BadRequestHttpException('Order not found');
            }

            if ($order->status !== Order::STATUS_ACTIVE) {
                throw new BadRequestHttpException('Only active orders can be modified');
            }

            $order->load(Yii::$app->request->post(), '');

            if (!$order->save()) {
                throw new BadRequestHttpException(json_encode($order->errors));
            }

            // Используем новый метод
            $items = Yii::$app->request->post('items', []);
            $this->processExistingOrderItems($order, $items);

            $transaction->commit();

            return $order;
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw new BadRequestHttpException($e->getMessage());
        }
    }

    /**
     * @param $id
     * @return Order
     * @throws BadRequestHttpException
     * @throws ServerErrorHttpException
     * @throws Exception
     * Завершение заказа
     */
    public function actionComplete($id)
    {
        $order = Order::findOne($id);

        if (!$order) {
            throw new BadRequestHttpException('Заказ не найден');
        }

        if ($order->status !== Order::STATUS_ACTIVE) {
            throw new BadRequestHttpException('Только активные заказы могут быть завершены');
        }

        $order->status = Order::STATUS_COMPLETED;
        $order->completed_at = date('Y-m-d H:i:s');

        if (!$order->save()) {
            throw new ServerErrorHttpException('Ошибка завершения заказа');
        }

        return $order;
    }

    /**
     * @param $id
     * @return Order
     * @throws BadRequestHttpException
     * Отмена заказа
     */
    public function actionCancel($id)
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $order = Order::findOne($id);

            if (!$order) {
                throw new BadRequestHttpException('Order not found');
            }

            if ($order->status !== Order::STATUS_ACTIVE) {
                throw new BadRequestHttpException('Only active orders can be canceled');
            }

            $order->status = Order::STATUS_CANCELED;

            if (!$order->save()) {
                throw new ServerErrorHttpException('Failed to cancel order');
            }

            // Возвращаем товары на склад
            foreach ($order->items as $item) {
                $this->updateStockForOrderItem(
                    $item->product_id, // product_id из модели OrderItem
                    $order->warehouse_id,
                    $item->count, // положительное значение для возврата
                    StockMovement::TYPE_RETURN,
                    $order->id
                );
            }

            $transaction->commit();
            return $order;
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw new BadRequestHttpException($e->getMessage());
        }
    }

    /**
     * @param $id
     * @return Order
     * @throws BadRequestHttpException
     * Возобновление заказа и проверка остатков
     */
    public function actionResume($id)
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $order = Order::findOne($id);

            if (!$order) {
                throw new BadRequestHttpException('Заказ не найден');
            }

            if ($order->status !== Order::STATUS_CANCELED) {
                throw new BadRequestHttpException('Только отмененные заказы можно возобновить');
            }

            // Проверяем доступность товаров
            foreach ($order->items as $item) {
                $stock = Stock::find()
                    ->where([
                        'product_id' => $item->product_id,
                        'warehouse_id' => $order->warehouse_id
                    ])
                    ->one();

                if (!$stock || $stock->stock < $item->count) {
                    throw new BadRequestHttpException(
                        "Not enough stock for product {$item->product_id}"
                    );
                }
            }

            $this->processExistingOrderItems($order, $order->items);

            $order->status = Order::STATUS_ACTIVE;

            if (!$order->save()) {
                throw new ServerErrorHttpException('Ошибка возобновления заказа');
            }

            // Снова списываем товары
            $this->processOrderItems($order->id, $order->items, true);

            $transaction->commit();

            return $order;
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw new BadRequestHttpException($e->getMessage());
        }
    }

    /**
     * @param $orderId
     * @param $items
     * @param $reduceStock
     * @return void
     * @throws BadRequestHttpException
     * @throws Exception
     * @throws NotFoundHttpException
     * @throws ServerErrorHttpException
     * Общая обработка позиций заказа
     */
    protected function processOrderItems($orderId, $items, $reduceStock)
    {
        $order = $this->findOrder($orderId);

        foreach ($items as $itemData) {
            $item = new OrderItem([
                'order_id' => $orderId,
                'product_id' => $itemData['product_id'],
                'count' => $itemData['count']
            ]);

            if (!$item->save()) {
                throw new BadRequestHttpException(json_encode($item->errors));
            }

            // Обновляем остатки на складе
            if ($reduceStock) {
                $this->updateStockForOrderItem(
                    $itemData['product_id'],
                    $order->warehouse_id,
                    -$itemData['count'],
                    StockMovement::TYPE_ORDER,
                    $order->id
                );
            } else {
                // Возвращаем товар
                $this->updateStockForOrderItem(
                    $itemData['product_id'],
                    $order->warehouse_id,
                    $itemData['count'],
                    StockMovement::TYPE_RETURN,
                    $order->id
                );
            }
        }
    }

    protected function processExistingOrderItems($order, $newItems)
    {
        if (empty($newItems)) {
            throw new BadRequestHttpException('Заказ должен содержать как минимум один продукт');
        }

        // Удаляем старые позиции и возвращаем товары
        foreach ($order->items as $existingItem) {
            $this->updateStockForOrderItem(
                $existingItem->product_id,
                $order->warehouse_id,
                $existingItem->count,
                StockMovement::TYPE_RETURN,
                $order->id
            );
            $existingItem->delete();
        }

        // Добавляем новые позиции
        foreach ($newItems as $itemData) {
            $item = new OrderItem([
                'order_id' => $order->id,
                'product_id' => $itemData['product_id'],
                'count' => $itemData['count']
            ]);

            if (!$item->save()) {
                throw new BadRequestHttpException(json_encode($item->errors));
            }

            $this->updateStockForOrderItem(
                $itemData['product_id'],
                $order->warehouse_id,
                -$itemData['count'],
                StockMovement::TYPE_ORDER,
                $order->id
            );
        }
    }

    /**
     * @param $productId
     * @param $warehouseId
     * @param $quantity
     * @return void
     * @throws BadRequestHttpException
     * @throws Exception
     * @throws ServerErrorHttpException
     * Обновление остатков на складе
     */
    protected function updateStock($productId, $warehouseId, $quantity)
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

        $stock->stock += $quantity;

        if ($stock->stock < 0) {
            throw new BadRequestHttpException(
                "Нет остатков для продукта {$productId}"
            );
        }

        if (!$stock->save()) {
            throw new ServerErrorHttpException('Ошибка обновления остатков');
        }
    }

    /**
     * @param $id
     * @return Order|null
     * @throws NotFoundHttpException
     * Поиск заказа
     */
    protected function findOrder($id)
    {
        if (($model = Order::findOne($id)) !== null) {
            return $model;
        }

        throw new NotFoundHttpException('Заказ не найден');
    }

    /**
     * @param $productId
     * @param $warehouseId
     * @param $quantityChange
     * @param $movementType
     * @param $relatedId
     * @return bool
     * @throws Exception
     * Вспомогательный метод обновления остатков
     */
    protected function updateStockForOrderItem($productId, $warehouseId, $quantityChange, $movementType, $relatedId = null) : void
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

        if (!$stock->updateStock($quantityChange, $movementType, $relatedId)) {
            throw new ServerErrorHttpException("Failed to update stock for product {$productId}");
        }
    }
}