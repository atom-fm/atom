<?php

declare(strict_types=1);

namespace Atom\Yii2;

use Atom\Client\Assets;
use yii\web\AssetBundle;
use yii\web\View;

final class AtomClientAsset extends AssetBundle
{
    public $sourcePath = Assets::DIRECTORY;
    public $js = ["atom.js", "morphdom.js", "atom-morphdom.js"];
    public $jsOptions = ["position" => View::POS_HEAD, "defer" => true];
}
