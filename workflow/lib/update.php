<?php

/**
 * Install update
 * run by Alfred when the update result is actioned,
 * the release download URL is the first argument
 */

require_once dirname(__DIR__, 2) . '/alfred/Alfred.php';
require_once dirname(__DIR__) . '/updater.php';

echo Workflow\Updater::install(isset($argv[1]) ? $argv[1] : '');
