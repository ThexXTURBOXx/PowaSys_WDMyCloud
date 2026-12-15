<?php
// PowaSys management actions (JSON), for NAS admins only - see manage_helpers.php
require __DIR__.'/manage_helpers.php';

manage_require_admin('powasys');

$app_path    = dirname(__DIR__);
$data_path   = dirname($app_path).'/_powasys';
$config_file = $data_path.'/config.local.php';

require_once $app_path.'/web/config.php';

function powasys_write_settings(string $config_file, array $settings): void
{
    $contents = "<?php\nreturn ".var_export($settings, true).";\n";

    if (!manage_write_file($config_file, $contents) || !chmod($config_file, 0600)) {
        manage_fail(500, 'PowaSys could not securely save the settings file.');
    }

    if (function_exists('opcache_invalidate')) {
        opcache_invalidate($config_file, true);
    }
}

function powasys_token_list(array $tokens): array
{
    $publicTokens = [];

    foreach ($tokens as $token) {
        $publicTokens[] = ['id' => $token['id'], 'label' => $token['label']];
        $publicTokens[count($publicTokens) - 1]['allowWrites'] = $token['allowWrites'];
    }

    return $publicTokens;
}

$action = isset($_GET['action']) ? $_GET['action'] : 'settings';

if ($action === 'status') {
    $mysql = [
        'extensionLoaded' => extension_loaded('mysqli'),
        'connected'       => null,
        'error'           => null,
    ];

    if (!$mysql['extensionLoaded']) {
        $mysql['error'] = 'The mysqli extension is not loaded.';
    } else {
        $connection = mysqli_init();

        if ($connection === false) {
            $mysql['connected'] = false;
            $mysql['error']     = 'Could not initialize the MySQL client.';
        } else {
            mysqli_options($connection, MYSQLI_OPT_CONNECT_TIMEOUT, 3);

            try {
                $mysql['connected'] = @mysqli_real_connect(
                    $connection,
                    $settings['mysqlHost'],
                    $settings['mysqlName'],
                    $settings['mysqlPass'],
                    $settings['mysqlData']
                );

                if (!$mysql['connected']) {
                    $mysql['error'] = 'Could not connect to the configured MySQL database.';
                }
            } catch (mysqli_sql_exception $exception) {
                $mysql['connected'] = false;
                $mysql['error']     = 'Could not connect to the configured MySQL database.';
            } finally {
                mysqli_close($connection);
            }
        }
    }

    manage_json([
        'php'   => ['running' => true, 'version' => PHP_VERSION],
        'mysql' => $mysql,
    ]);
}

if ($action === 'settings') {
    manage_json([
        'mysqlHost'    => $settings['mysqlHost'],
        'mysqlName'    => $settings['mysqlName'],
        'mysqlData'    => $settings['mysqlData'],
        'hasMysqlPass' => $settings['mysqlPass'] !== '',
        'powas'        => $settings['powas'],
        'apiTokens'    => powasys_token_list($settings['apiTokens']),
    ]);
}

manage_require_action('powasys');

if ($action === 'create-token') {
    $label = isset($_POST['label']) && is_string($_POST['label']) ? trim($_POST['label']) : '';
    $token = isset($_POST['token']) && is_string($_POST['token']) ? $_POST['token'] : '';
    $allowWrites = $_POST['allowWrites'] ?? '0';

    if ($label === '' || strlen($label) > 80) {
        manage_fail(400, 'A token label of 1 to 80 characters is required.');
    }
    if (!is_string($allowWrites) || !in_array($allowWrites, ['0', '1'], true)) {
        manage_fail(400, 'The token write permission was invalid.');
    }

    if ($token === '') {
        $token = bin2hex(random_bytes(32));
    } elseif (!preg_match('/\A[A-Za-z0-9._~-]{16,255}\z/', $token)) {
        manage_fail(400, 'Custom tokens must be 16 to 255 letters, numbers, dots, underscores, tildes, or hyphens.');
    }

    $hash = hash('sha256', $token);

    foreach ($settings['apiTokens'] as $savedToken) {
        if (hash_equals($savedToken['hash'], $hash)) {
            manage_fail(409, 'That token is already registered.');
        }
    }

    $settings['apiTokens'][] = [
        'id'    => bin2hex(random_bytes(16)),
        'label' => $label,
        'hash'  => $hash,
        'allowWrites' => $allowWrites === '1',
    ];
    powasys_write_settings($config_file, $settings);

    manage_json([
        'apiTokens' => powasys_token_list($settings['apiTokens']),
        'token'     => $token,
    ]);
}

if ($action === 'revoke-token') {
    $id = isset($_POST['id']) && is_string($_POST['id']) ? $_POST['id'] : '';

    if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) {
        manage_fail(400, 'A valid token ID is required.');
    }

    $tokens = array_values(array_filter(
        $settings['apiTokens'],
        static function (array $token) use ($id): bool {
            return !hash_equals($token['id'], $id);
        }
    ));

    if (count($tokens) === count($settings['apiTokens'])) {
        manage_fail(404, 'That token was not found.');
    }

    $settings['apiTokens'] = $tokens;
    powasys_write_settings($config_file, $settings);

    manage_json(['apiTokens' => powasys_token_list($settings['apiTokens'])]);
}

if ($action === 'save') {
    $values = [];

    foreach (['mysqlHost', 'mysqlName', 'mysqlPass', 'mysqlData'] as $key) {
        if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
            manage_fail(400, 'All database settings are required.');
        }

        $values[$key] = $key === 'mysqlPass' ? $_POST[$key] : trim($_POST[$key]);
    }

    foreach (['mysqlHost', 'mysqlName', 'mysqlData'] as $key) {
        if ($values[$key] === '' || strlen($values[$key]) > 255) {
            manage_fail(400, 'Database host, username, and database name must be provided (up to 255 characters).');
        }
    }

    if (strlen($values['mysqlPass']) > 255) {
        manage_fail(400, 'The database password must be no more than 255 characters.');
    }

    if (isset($_POST['clear_mysqlPass']) && $_POST['clear_mysqlPass'] === '1') {
        $values['mysqlPass'] = '';
    } elseif ($values['mysqlPass'] === '') {
        $values['mysqlPass'] = $settings['mysqlPass'];
    }

    $ids    = $_POST['powador_id'] ?? [];
    $names  = $_POST['powador_name'] ?? [];
    $colors = $_POST['powador_color'] ?? [];

    if (!is_array($ids) || !is_array($names) || !is_array($colors)
        || count($ids) !== count($names) || count($ids) !== count($colors)) {
        manage_fail(400, 'The Powador settings were incomplete. Please review the list and try again.');
    }

    $seen_ids = [];
    $powas    = [];

    foreach ($ids as $index => $raw_id) {
        $raw_name  = $names[$index] ?? null;
        $raw_color = $colors[$index] ?? null;
        $id        = is_string($raw_id) ? filter_var($raw_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        $name      = is_string($raw_name) ? trim($raw_name) : '';
        $color     = is_string($raw_color) ? strtolower(ltrim($raw_color, '#')) : '';

        if ($id === false || isset($seen_ids[$id])) {
            manage_fail(400, 'Each Powador must have a unique positive integer ID.');
        }
        if ($name === '' || strlen($name) > 100) {
            manage_fail(400, 'Each Powador name must be between 1 and 100 characters.');
        }
        if (!preg_match('/^[0-9a-f]{6}$/', $color)) {
            manage_fail(400, 'Each Powador color must be a six-digit hexadecimal color.');
        }

        $seen_ids[$id] = true;
        $powas[]       = ['id' => $id, 'name' => $name, 'color' => $color];
    }

    $settings = [
        'mysqlHost' => $values['mysqlHost'],
        'mysqlName' => $values['mysqlName'],
        'mysqlPass' => $values['mysqlPass'],
        'mysqlData' => $values['mysqlData'],
        'powas'     => $powas,
        'apiTokens' => $settings['apiTokens'],
    ];
    powasys_write_settings($config_file, $settings);

    manage_json([
        'mysqlHost'    => $settings['mysqlHost'],
        'mysqlName'    => $settings['mysqlName'],
        'mysqlData'    => $settings['mysqlData'],
        'hasMysqlPass' => $settings['mysqlPass'] !== '',
        'powas'        => $settings['powas'],
        'apiTokens'    => powasys_token_list($settings['apiTokens']),
    ]);
}

manage_fail(400, 'Unknown action');
