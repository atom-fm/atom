<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Page\PageAction;
use Yii;
use yii\base\DynamicModel;
use yii\web\Response;

final class ProductForm
{
    public function __construct(
        public readonly DynamicModel $input,
        private readonly \Closure $save,
    ) {}

    #[PageAction]
    public function submit(bool $commit): ?Response
    {
        $input = $this->input;
        foreach ($input->attributes as $field => $_) {
            $value = Yii::$app->request->post($field);
            $input->$field = is_string($value) ? $value : "";
        }
        if ($input->validate()) {
            return $commit ? ($this->save)() : null;
        }
        Yii::$app->response->statusCode = 422;
        return null;
    }
}
