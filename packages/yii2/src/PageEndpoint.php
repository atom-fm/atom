<?php

declare(strict_types=1);

namespace Atom\Yii2;

use Atom\Page\CompiledPageRoute;
use Atom\Page\InvalidPageParameterException;
use Yii;
use yii\base\Action;
use yii\web\BadRequestHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/** @internal */
final class PageEndpoint extends Action
{
    public CompiledPageRoute $plan;
    public array $verbs;

    public function run(): string|Response
    {
        $request = Yii::$app->request;
        if (!in_array($request->method, $this->verbs, true)) {
            throw new MethodNotAllowedHttpException();
        }

        $route = $this->plan->descriptor;
        /** @var Page $page */
        $page = Yii::createObject($this->plan->pageClass());
        // Yii merges matched path parameters into the query with path values taking precedence.
        $input = $request->getQueryParams();
        $path = array_intersect_key($input, $this->plan->placeholders);
        try {
            $parameters = $this->plan->parameters($page, $path, array_diff_key($input, $path));
        } catch (InvalidPageParameterException $error) {
            if ($error->source === "route") {
                throw new NotFoundHttpException($error->getMessage(), 0, $error);
            }
            throw new BadRequestHttpException($error->getMessage(), 0, $error);
        }
        if ($route->title !== null) {
            $this->controller->view->title = $route->title;
        }
        return $page->handlePage($this->controller, $this->uniqueId, $parameters);
    }
}
