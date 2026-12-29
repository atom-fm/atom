<?php

declare(strict_types=1);

namespace Atom\Yii1;

use Atom\Client\Assets;
use CClientScript;
use Yii;

final class AtomClient
{
    public static function register(): void
    {
        $assets = Yii::app()->getAssetManager();
        $scripts = Yii::app()->getClientScript();
        foreach (["atom.js", "morphdom.js", "atom-morphdom.js"] as $name) {
            $url = $assets->publish(Assets::DIRECTORY . "/" . $name);
            $scripts->registerScriptFile($url, CClientScript::POS_HEAD, ["defer" => "defer"]);
        }
    }
}
