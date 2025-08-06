<?php

namespace app\controllers\api;

use yii\rest\ActiveController;

class WarehouseController extends ActiveController
{
    public $modelClass = 'app\models\Warehouse';

    public function actions()
    {
        $actions = parent::actions();
        unset($actions['create'], $actions['update'], $actions['delete']);
        return $actions;
    }
}