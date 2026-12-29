<?php

declare(strict_types=1);

namespace BrowserTests\Yii3;

use Atom\Page\State;
use Atom\Yii3\Page;
use BrowserTests\Draft;

require_once __DIR__ . "/Draft.php";

final class StatePage extends Page
{
    public bool $usesAssetBundle = false;
    public string $tokenField = "_csrf";

    #[State]
    public readonly Draft $draft;

    public function __construct()
    {
        $this->draft = new Draft();
    }
}
