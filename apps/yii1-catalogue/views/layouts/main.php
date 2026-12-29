<?php

declare(strict_types=1);

use Atom\Components\Components;
use Atom\Yii1\AtomClient;

AtomClient::register();
foreach (["tabler/tabler.min.css", "css/dialog.css"] as $file) {
    $url = Yii::app()->assetManager->publish(Components::resourceDirectory() . "/" . $file);
    Yii::app()->clientScript->registerCssFile($url);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= CHtml::encode($this->pageTitle) ?> &middot; Workshop Supply</title>
</head>
<body>
<?= $content ?>
</body>
</html>
