<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Page\PageAction;
use Atom\Yii1\Redirect;
use Yii;

final class ProductForm
{
    public function __construct(
        public readonly ProductInput $input,
        private readonly \Closure $save,
    ) {}

    #[PageAction]
    public function submit(bool $commit): ?Redirect
    {
        $input = $this->input;
        foreach ($input->attributes as $field => $_) {
            $value = Yii::app()->request->getPost($field);
            $input->$field = is_string($value) ? $value : "";
        }
        if ($input->validate()) {
            return $commit ? ($this->save)() : null;
        }
        http_response_code(422);
        return null;
    }
}
