<?php

declare(strict_types=1);

use Gist\Api\Smoke\Runner;

ini_set('display_errors', '0');

require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/smoke/Guard.php';
require_once __DIR__ . '/smoke/Smoke.php';
require_once __DIR__ . '/smoke/Runner.php';

exit(Runner::main(getenv()));
