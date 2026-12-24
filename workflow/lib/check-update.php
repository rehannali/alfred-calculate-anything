<?php

/**
 * Check update
 * started in the background by Workflow\Updater::available()
 */

require_once dirname(__DIR__, 2) . '/alfred/Alfred.php';
require_once dirname(__DIR__) . '/updater.php';

Workflow\Updater::refresh();
