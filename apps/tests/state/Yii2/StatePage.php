<?php

declare(strict_types=1);

namespace BrowserTests\Yii2;

use Atom\Page\FromQuery;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Atom\Yii2\RoutedPage;
use BrowserTests\Draft;

require_once dirname(__DIR__) . "/Draft.php";

#[PageRoute("/browser-state")]
final class StatePage extends RoutedPage
{
    public bool $usesAssetBundle = true;
    public string $tokenField = "_csrf";

    #[FromQuery]
    public int $workspace = 1;

    #[State]
    public readonly Draft $draft;

    public function init(): void
    {
        $this->draft ??= new Draft();
        \Yii::$app->view->title = "Initial count " . $this->draft->item->count . " in workspace " . $this->workspace;
    }
}
