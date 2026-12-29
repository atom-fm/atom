<?php

declare(strict_types=1);

use Atom\Components\Components;
use Atom\Yii2\AtomClientAsset;
use yii\helpers\Html;
use yii\web\View;

/** @var View $this */
/** @var string $content */
AtomClientAsset::register($this);
foreach (["tabler/tabler.min.css", "css/dialog.css"] as $file) {
    [, $url] = $this->getAssetManager()->publish(Components::resourceDirectory() . "/" . $file);
    $this->registerCssFile($url);
}
$this->beginPage();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= Html::encode($this->title) ?> · Workshop Supply</title>
    <?php $this->head() ?>
</head>
<body>
<?php $this->beginBody() ?>
<?= $content ?>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage() ?>
