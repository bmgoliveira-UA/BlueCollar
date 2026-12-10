<?php
// config/ai.php
declare(strict_types=1);

use App\Support\Env;

$driver = Env::get('AI_DRIVER', 'fake');

// The fake driver makes no network calls, so it needs no key or model
$real = $driver === 'openai';

$ca = Env::get('AI_CA_BUNDLE', '');

// A relative path is resolved from the project root
if ($ca !== '' && !str_starts_with($ca, '/')) {
    $ca = dirname(__DIR__) . '/' . $ca;
}

return [
    'driver'    => $driver,
    'api_key'   => $real ? Env::require('AI_API_KEY') : '',
    'model'     => $real ? Env::require('AI_MODEL') : '',
    'base_url'  => Env::get('AI_BASE_URL', 'https://api.openai.com/v1'),
    'timeout'   => (int) Env::get('AI_TIMEOUT', '30'),
    'ca_bundle' => $ca,
];