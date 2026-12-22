<?php

/*
 * FF ARENA — front controller for the "split" layout (project outside the web root).
 *
 *   /home/CPANELUSER/ff_arena/      <- whole Laravel project (NOT web-accessible)
 *   /home/CPANELUSER/public_html/   <- domain document root: contents of ff_arena/public + this index.php
 *
 * Also create ff_arena/.public_path containing the absolute path of the document root
 * (e.g. /home/CPANELUSER/public_html) so artisan, cron and config:cache use the same public folder.
 * Set $project below if your project folder has a different name.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$project = dirname(__DIR__).'/ff_arena';

if (file_exists($maintenance = $project.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $project.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $project.'/bootstrap/app.php';

// Same value as .public_path; kept here so the site still works if that file is missing.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
