<?php

require_once('../api_auth.php');
powasys_require_api_token(true);

function powasys_insert_response(int $status, array $response): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    echo json_encode($response);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST, OPTIONS');
    powasys_insert_response(405, ['error' => 'Use POST to insert an entry.']);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (!is_string($contentType) || !preg_match('/\Aapplication\/json(?:\s*;|$)/i', $contentType)) {
    powasys_insert_response(415, ['error' => 'Content-Type must be application/json.']);
}

$body = file_get_contents('php://input');
if ($body === false || $body === '' || strlen($body) > 8192) {
    powasys_insert_response(400, ['error' => 'The JSON request body is missing or too large.']);
}

try {
    $entry = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    powasys_insert_response(400, ['error' => 'The request body must contain valid JSON.']);
}

$requiredFields = [
    'powadorId', 'state', 'genVoltage', 'genCurrent', 'genPower',
    'netVoltage', 'netCurrent', 'netPower', 'temperature',
];

if (!is_array($entry) || array_diff($requiredFields, array_keys($entry)) !== []) {
    powasys_insert_response(400, ['error' => 'The request must include all entry fields.']);
}

$hasTime = array_key_exists('time', $entry);
$hasOffset = array_key_exists('offset', $entry);
if ($hasTime === $hasOffset) {
    powasys_insert_response(400, ['error' => 'Provide exactly one of time or offset.']);
}

if ($hasTime) {
    $timeValue = $entry['time'];
    if (!is_string($timeValue)) {
        powasys_insert_response(400, ['error' => 'time must use the YYYY-MM-DD HH:MM:SS format.']);
    }

    $date = DateTime::createFromFormat('!Y-m-d H:i:s', $timeValue);
    $dateErrors = DateTime::getLastErrors();
    if ($date === false
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $date->format('Y-m-d H:i:s') !== $timeValue) {
        powasys_insert_response(400, ['error' => 'time must use the YYYY-MM-DD HH:MM:SS format.']);
    }

    $timeExpression = '?';
    $timeType = 's';
} else {
    $timeValue = $entry['offset'];
    if (!is_int($timeValue) || $timeValue < 0) {
        powasys_insert_response(400, ['error' => 'offset must be a non-negative integer number of seconds.']);
    }

    $timeExpression = 'DATE_SUB(NOW(), INTERVAL ? SECOND)';
    $timeType = 'i';
}

$powadorId = filter_var($entry['powadorId'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$configuredPowador = false;
foreach ($settings['powas'] as $powador) {
    if ($powador['id'] === $powadorId) {
        $configuredPowador = true;
        break;
    }
}
if ($powadorId === false || !$configuredPowador) {
    powasys_insert_response(400, ['error' => 'powadorId must identify a configured Powador.']);
}

$state = $entry['state'];
if ((!is_string($state) && !is_int($state)) || (string)$state === '' || strlen((string)$state) > 255) {
    powasys_insert_response(400, ['error' => 'state must be a non-empty string or integer of at most 255 characters.']);
}
$state = (string)$state;

$metrics = [];
foreach (['genVoltage', 'genCurrent', 'genPower', 'netVoltage', 'netCurrent', 'netPower', 'temperature'] as $field) {
    $value = $entry[$field];
    if ((!is_int($value) && !is_float($value)) || !is_finite((float)$value)) {
        powasys_insert_response(400, ['error' => $field.' must be a finite JSON number.']);
    }

    $metrics[$field] = (float)$value;
}

try {
    $connection = @mysqli_connect($mysqlHost, $mysqlName, $mysqlPass, $mysqlData);
} catch (mysqli_sql_exception $exception) {
    $connection = false;
}

if ($connection === false) {
    powasys_insert_response(500, ['error' => 'Could not connect to the configured database.']);
}

try {
    $statement = mysqli_prepare(
        $connection,
        'INSERT INTO entries(time,powadorId,state,genVoltage,genCurrent,genPower,netVoltage,netCurrent,netPower,temperature) '
        .'VALUES('.$timeExpression.',?,?,?,?,?,?,?,?,?)'
    );

    if ($statement === false) {
        mysqli_close($connection);
        powasys_insert_response(500, ['error' => 'The database could not prepare the entry.']);
    }

    $bound = mysqli_stmt_bind_param(
        $statement,
        $timeType.'isddddddd',
        $timeValue,
        $powadorId,
        $state,
        $metrics['genVoltage'],
        $metrics['genCurrent'],
        $metrics['genPower'],
        $metrics['netVoltage'],
        $metrics['netCurrent'],
        $metrics['netPower'],
        $metrics['temperature']
    );
    if (!$bound || !mysqli_stmt_execute($statement)) {
        mysqli_stmt_close($statement);
        mysqli_close($connection);
        powasys_insert_response(500, ['error' => 'The database could not insert the entry.']);
    }

    $insertedId = mysqli_insert_id($connection);
    mysqli_stmt_close($statement);
    mysqli_close($connection);
} catch (mysqli_sql_exception $exception) {
    if (isset($statement) && $statement instanceof mysqli_stmt) {
        mysqli_stmt_close($statement);
    }
    mysqli_close($connection);
    powasys_insert_response(500, ['error' => 'The database could not insert the entry.']);
}

powasys_insert_response(201, ['ok' => true, 'id' => $insertedId]);
