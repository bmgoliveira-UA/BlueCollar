<?php

declare(strict_types=1);

require_once __DIR__ .'/../vendor/autoload.php';

use App\Support\Config;
use App\Support\ENV;

ENV::load(dirname(__DIR__));