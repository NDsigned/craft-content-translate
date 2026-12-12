<?php

/**
 * Boots the Craft project the plugin is installed in (see phpunit.xml).
 */

$projectPath = getenv('CRAFT_PROJECT_PATH') ?: dirname(__DIR__, 4);
if (!is_file($projectPath . '/bootstrap.php')) {
    fwrite(STDERR, "No Craft project found at $projectPath. Set CRAFT_PROJECT_PATH.\n");
    exit(1);
}

require $projectPath . '/bootstrap.php';
require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
require __DIR__ . '/IntegrationTestCase.php';
