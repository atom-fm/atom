<?php

declare(strict_types=1);

namespace BrowserTests\Yii1;

use Atom\Page\State;
use Atom\Yii1\Page;
use BrowserTests\Draft;

require_once __DIR__ . "/Draft.php";

final class StatePage extends Page
{
    public bool $usesAssetBundle = true;
    public string $tokenField = "_csrf";

    #[State]
    public readonly Draft $draft;

    public function run(): void
    {
        $this->draft = new Draft();
        $this->respond();
    }
}
