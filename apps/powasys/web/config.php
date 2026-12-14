<?php

require_once(__DIR__ . '/types.php');

$settings = [
    'mysqlHost' => 'localhost',
    'mysqlName' => 'powasys',
    'mysqlPass' => '',
    'mysqlData' => 'powasys',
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
