<?php

declare(strict_types=1);

namespace Atom\Yii1;

use Atom\Page\CompiledPageRoute;
use Atom\Page\InvalidPageParameterException;
use CAction;
use CHttpException;
use Yii;

/** @internal */
final class PageEndpoint extends CAction
{
    public CompiledPageRoute $plan;

    public function run(): void
    {
        $method = Yii::app()->request->getRequestType();
        if ($method === "POST" && !in_array("POST", $this->plan->actionMethods, true)) {
            throw new CHttpException(405, "Page does not accept actions.");
        }
        /** @var PageController $controller */
        $controller = $this->getController();
        $page = $controller->createPage($this->plan->descriptor->pageClass);
        $keys = $this->plan->placeholders;
        try {
            $parameters = $this->plan->parameters(
                $page, array_intersect_key($_GET, $keys), array_diff_key($_GET, $keys),
            );
        } catch (InvalidPageParameterException $error) {
            throw new CHttpException($error->source === "route" ? 404 : 400, $error->getMessage());
        }
        $page->handlePage($controller, $this->getId(), $parameters);
    }
}
