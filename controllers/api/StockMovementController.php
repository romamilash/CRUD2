<?php

namespace app\controllers\api;

use Yii;
use yii\rest\ActiveController;
use yii\data\ActiveDataProvider;
use app\models\StockMovement;

class StockMovementController extends ActiveController
{
    public $modelClass = 'app\models\StockMovement';

    public function actions()
    {
        $actions = parent::actions();
        $actions['index']['prepareDataProvider'] = [$this, 'prepareDataProvider'];
        return $actions;
    }

    public function prepareDataProvider()
    {
        $query = StockMovement::find()
            ->with(['product', 'warehouse'])
            ->orderBy(['created_at' => SORT_DESC]);

        // Фильтрация по товару
        if ($productId = Yii::$app->request->get('product_id')) {
            $query->andWhere(['product_id' => $productId]);
        }

        // Фильтрация по складу
        if ($warehouseId = Yii::$app->request->get('warehouse_id')) {
            $query->andWhere(['warehouse_id' => $warehouseId]);
        }

        // Фильтрация по дате (от)
        if ($dateFrom = Yii::$app->request->get('date_from')) {
            $query->andWhere(['>=', 'created_at', $dateFrom]);
        }

        // Фильтрация по дате (до)
        if ($dateTo = Yii::$app->request->get('date_to')) {
            $query->andWhere(['<=', 'created_at', $dateTo]);
        }

        // Фильтрация по типу движения
        if ($type = Yii::$app->request->get('type')) {
            $query->andWhere(['movement_type' => $type]);
        }

        return new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => Yii::$app->request->get('per-page', 20),
            ],
        ]);
    }
}