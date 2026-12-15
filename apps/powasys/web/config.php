<?php

require_once(__DIR__ . '/types.php');

$settings = [
    'mysqlHost' => 'localhost',
    'mysqlName' => 'powasys',
    'mysqlPass' => '',
    'mysqlData' => 'powasys',
    'apiTokens' => [],
    'powas' => [
        ['id' => 1, 'name' => 'Powador 1', 'color' => '0000ff'],
        ['id' => 2, 'name' => 'Powador 2', 'color' => '00ff00']
    ]
];

$settingsPath = dirname(dirname(__DIR__)) . '/_powasys/config.local.php';
if (is_file($settingsPath)) {
    $savedSettings = require($settingsPath);
    if (!is_array($savedSettings)) {
        throw new RuntimeException('Invalid PowaSys configuration file.');
    }
    $settings = array_merge($settings, $savedSettings);
}

foreach (['mysqlHost', 'mysqlName', 'mysqlPass', 'mysqlData'] as $key) {
    if (!is_string($settings[$key])) {
        throw new RuntimeException('Invalid PowaSys database configuration.');
    }
}
if (!is_array($settings['powas'])) {
    throw new RuntimeException('Invalid PowaSys inverter configuration.');
}
if (!is_array($settings['apiTokens'])) {
    throw new RuntimeException('Invalid PowaSys API token configuration.');
}

foreach ($settings['apiTokens'] as $index => $apiToken) {
    if (!is_array($apiToken)
        || !isset($apiToken['id'], $apiToken['label'], $apiToken['hash'])
        || !is_string($apiToken['id'])
        || !preg_match('/\A[a-f0-9]{32}\z/', $apiToken['id'])
        || !is_string($apiToken['label'])
        || $apiToken['label'] === ''
        || strlen($apiToken['label']) > 80
        || !is_string($apiToken['hash'])
        || !preg_match('/\A[a-f0-9]{64}\z/', $apiToken['hash'])) {
        throw new RuntimeException('Invalid PowaSys API token configuration.');
    }

    if (!array_key_exists('allowWrites', $apiToken)) {
        $settings['apiTokens'][$index]['allowWrites'] = false;
    } elseif (!is_bool($apiToken['allowWrites'])) {
        throw new RuntimeException('Invalid PowaSys API token configuration.');
    }
}

$mysqlHost = $settings['mysqlHost'];
$mysqlName = $settings['mysqlName'];
$mysqlPass = $settings['mysqlPass'];
$mysqlData = $settings['mysqlData'];
$powas = [];

foreach ($settings['powas'] as $powador) {
    if (!is_array($powador) || !isset($powador['id'], $powador['name'], $powador['color'])) {
        throw new RuntimeException('Invalid PowaSys inverter configuration.');
    }
    $powas[] = new Powador($powador['id'], $powador['name'], $powador['color']);
}
