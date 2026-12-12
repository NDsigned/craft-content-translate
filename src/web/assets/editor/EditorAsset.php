<?php

namespace ndsigned\contenttranslate\web\assets\editor;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;

class EditorAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/dist';
        $this->depends = [CpAsset::class];
        $this->js = ['editor.js'];
        $this->css = ['editor.css'];
        parent::init();
    }
}
