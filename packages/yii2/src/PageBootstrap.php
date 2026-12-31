<?php

declare(strict_types=1);

namespace Atom\Yii2;

use Atom\Page\PageDiscovery;
use Atom\Page\PageDiscoveryException;
use Atom\Page\PageRouteCompiler;
use Yii;
use yii\base\BaseObject;
use yii\base\BootstrapInterface;
use yii\base\InvalidConfigException;
use yii\web\Application;

final class PageBootstrap extends BaseObject implements BootstrapInterface
{
    public string $directory = "@app/Pages";
    public string $controllerId = "atom-page";
    public ?string $templateDirectory = null;
    public ?string $viewPath = null;
    /** @var array<string, array|string> Yii controller behaviors keyed by name. */
    public array $behaviors = [];

    public function bootstrap($app): void
    {
        if (!$app instanceof Application) {
            return;
        }
        $manager = $app->urlManager;
        if (!$manager->enablePrettyUrl || !$manager->enableStrictParsing) {
            throw new InvalidConfigException("Atom routes require pretty URLs and strict parsing.");
        }
        if (isset($app->controllerMap[$this->controllerId])) {
            throw new InvalidConfigException("Duplicate controller ID: " . $this->controllerId);
        }

        try {
            $routes = (new PageDiscovery())->discover(Yii::getAlias($this->directory), RoutedPage::class);
            $compiled = (new PageRouteCompiler())->compile($routes);
        } catch (PageDiscoveryException $error) {
            throw new InvalidConfigException($error->getMessage(), 0, $error);
        }

        $pages = $rules = [];
        foreach ($compiled as $plan) {
            $route = $plan->descriptor;
            if ($route->middlewares !== []) {
                throw new InvalidConfigException("Use Yii filters instead of Atom middleware for {$route->path}.");
            }
            $path = trim($route->path, "/");
            $pattern = $path;
            foreach ($plan->placeholders as $key => $type) {
                $pattern = str_replace("{{$key}}", $type === "int" ? "<{$key}:\\d+>" : "<{$key}>", $pattern);
            }
            $id = $route->name ?? "page-" . sha1($path);
            if (!preg_match('/^[a-zA-Z0-9_.-]+$/D', $id) || isset($pages[$id])) {
                throw new InvalidConfigException("Invalid or duplicate Yii action ID: {$id}");
            }
            $verbs = in_array("POST", $plan->actionMethods, true) ? ["GET", "HEAD", "POST"] : ["GET", "HEAD"];
            $pages[$id] = ["class" => PageEndpoint::class, "plan" => $plan, "verbs" => $verbs];
            $rules[] = ["pattern" => $pattern, "route" => "{$this->controllerId}/{$id}", "verb" => $verbs];
        }
        $manager->addRules($rules);
        $controller = ["class" => PageController::class, "pages" => $pages];
        if ($this->templateDirectory !== null) {
            $controller["templateDirectory"] = Yii::getAlias($this->templateDirectory);
        }
        if ($this->viewPath !== null) {
            $controller["viewPath"] = Yii::getAlias($this->viewPath);
        }
        foreach ($this->behaviors as $name => $behavior) {
            $controller["as " . $name] = $behavior;
        }
        $app->controllerMap[$this->controllerId] = $controller;
    }
}
