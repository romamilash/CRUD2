<?php

namespace app\controllers\api;

use app\models\Product;
use yii\rest\ActiveController;
use yii\data\ActiveDataProvider;

class ProductController extends ActiveController
{
    public $modelClass = 'app\models\Product';

    public function actions()
    {
        $actions = parent::actions();
        unset($actions['create'], $actions['update'], $actions['delete']);

        $actions['index']['prepareDataProvider'] = [$this, 'prepareDataProvider'];

        return $actions;
    }

    public function prepareDataProvider()
    {
        return new ActiveDataProvider([
            'query' => Product::find()->with('stocks'),
        ]);
    }
}