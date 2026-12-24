<?php

/**
 * Process
 *
 * Copyright (c) 2020 biati digital
 * This software is released under the MIT License.
 * https://opensource.org/licenses/MIT
 *
 * @author biati digital <https://www.biati.digital>
 * @version 2.0.1
 * @create date 12-11-2019
 * @modify date 06-09-2020
 */

if (getenv('alfred_debug')) {
    error_reporting(E_ALL);
    error_reporting(-1);
    ini_set('error_reporting', E_ALL);
}

// Alfred parses stdout as JSON, so warnings and deprecations must go
// to stderr (visible in the workflow debugger) instead
ini_set('display_errors', 'stderr');

require_once __DIR__ . '/autoload.php';
require_once __DIR__ . '/alfred/Alfred.php';
require_once __DIR__ . '/workflow/calculateanything.php';
require_once __DIR__ . '/workflow/updater.php';

use function Alfred\cleanQuery;

$query = cleanQuery($query);
$action = isset($action) ? $action : '';
$calculate = new Workflow\CalculateAnything($query);
$processed = [];
$alfred = ['items' => []];

switch ($action) {
    case 'vat':
        $processed = $calculate->processVat();
        break;
    case 'time':
        $processed = $calculate->processTime();
        break;
    case 'color':
        $processed = $calculate->processColor();
        break;
    case 'math':
        $processed = $calculate->processMath();
        break;
    default:
        $processed = $calculate->processQuery();
}

if (!empty($processed['rerun'])) {
    $alfred['rerun'] = $processed['rerun'];
    unset($processed['rerun']);

    if (!isset($processed['variables'])) {
        $processed['variables'] = [];
    }

    $processed['variables']['rerun'] = true;
}

if (isset($processed['variables'])) {
    $alfred['variables'] = $processed['variables'];
    unset($processed['variables']);
}

// Offer an available update below the results
if (!empty($processed) && is_array($processed)) {
    $update = Workflow\Updater::available();
    if ($update) {
        $strings = \Alfred\getTranslation('general');
        $processed[] = [
            'title' => $strings['update_available'] . ': ' . $update['version'],
            'subtitle' => $strings['update_available_subtitle'],
            'arg' => $update['url'],
            'valid' => true,
            'icon' => ['path' => 'icon.png'],
            'variables' => ['action' => 'update'],
        ];
    }
}

if ($processed) {
    $alfred['items'] = $processed;
    echo json_encode($alfred);
    exit(0);
}

echo json_encode($alfred);
exit(0);
