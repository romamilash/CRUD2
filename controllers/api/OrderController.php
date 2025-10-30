<?php

namespace app\controllers\api;

use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Exception;
use yii\rest\ActiveController;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;
use yii\web\ServerErrorHttpException;
use app\models\Order;

class OrderController extends ActiveController
{
    public $modelClass = 'app\models\Order';

    public function actions()
    {
        $actions = parent::actions();
        $actions['index']['prepareDataProvider'] = [$this, 'prepareDataProvider'];
        unset($actions['create'], $actions['update']);
        return $actions;
    }

    public function prepareDataProvider()
    {
        $query = Order::find()->with('items', 'warehouse');

        if ($status = Yii::$app->request->get('status')) {
            $query->andWhere(['status' => $status]);
        }

        $pageSize = Yii::$app->request->get('per-page', 20);

        return new ActiveDataProvider([
            'query' => $query,
            'pagination' => ['pageSize' => $pageSize]
        ]);
    }

    public function actionCreate()
    {
        $order = new Order();
        $order->load(Yii::$app->request->post(), '');
        $items = Yii::$app->request->post('items', []);

        try {
            $order->createOrder($items);
            return $order;
        } catch (\Exception $e) {
            throw new BadRequestHttpException($e->getMessage());
        }
    }

    public function actionUpdate($id)
    {
        $order = Order::findOne($id);
        if (!$order) {
            throw new BadRequestHttpException('Order not found');
        }

        $order->load(Yii::$app->request->post(), '');
        $items = Yii::$app->request->post('items', []);

        try {
            $order->updateOrder($items);
            return $order;
        } catch (\Exception $e) {
            throw new BadRequestHttpException($e->getMessage());
        }
    }

    public function actionComplete($id)
    {
        $order = Order::findOne($id);
        if (!$order) {
            throw new BadRequestHttpException('Заказ не найден');
        }

        try {
            $order->complete();
            return $order;
        } catch (\Exception $e) {
            throw new BadRequestHttpException($e->getMessage());
        }
    }

    public function actionCancel($id)
    {
        $order = Order::findOne($id);
        if (!$order) {
            throw new BadRequestHttpException('Order not found');
        }

        try {
            $order->cancel();
            return $order;
        } catch (\Exception $e) {
            throw new BadRequestHttpException($e->getMessage());
        }
    }

    public function actionResume($id)
    {
        $order = Order::findOne($id);
        if (!$order) {
            throw new BadRequestHttpException('Заказ не найден');
        }

        try {
            $order->resume();
            return $order;
        } catch (\Exception $e) {
            throw new BadRequestHttpException($e->getMessage());
        }
    }
}