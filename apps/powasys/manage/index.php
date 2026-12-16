<?php
// PowaSys configuration, shown inside the NAS dashboard (CenterType 1) - for NAS admins only.
require __DIR__.'/manage_helpers.php';

manage_require_admin('powasys');

$app_path = dirname(__DIR__);
require_once $app_path.'/web/config.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?>
<div id="powasys-manage">
    <?php manage_styles('powasys-manage'); ?>

    <h2>PowaSys configuration</h2>
    <p>Set the database connection and the Powadors shown by PowaSys.</p>

    <h3>Status</h3>
    <table>
        <tr><td>PHP</td><td data-ps="status-php">Checking…</td></tr>
        <tr><td>MySQLi extension</td><td data-ps="status-mysqli">Checking…</td></tr>
        <tr><td>MySQL connection</td><td data-ps="status-mysql">Checking…</td></tr>
    </table>

    <form method="post" action="/apps/powasys/api.php?action=save" data-ps="form">
        <fieldset>
            <legend>Database</legend>
            <label>Host
                <input type="text" data-ps="mysqlHost" value="<?= htmlspecialchars($settings['mysqlHost'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" maxlength="255" required>
            </label>
            <label>Username
                <input type="text" data-ps="mysqlName" value="<?= htmlspecialchars($settings['mysqlName'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" maxlength="255" required>
            </label>
            <label>Password
                <input type="password" data-ps="mysqlPass" maxlength="255" autocomplete="new-password">
            </label>
            <p data-ps="password-status"><?= $settings['mysqlPass'] !== '' ? 'A password is saved.' : 'No password is set.' ?></p>
            <label><input type="checkbox" data-ps="clear_mysqlPass"> Clear the saved password</label>
            <label>Database name
                <input type="text" data-ps="mysqlData" value="<?= htmlspecialchars($settings['mysqlData'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" maxlength="255" required>
            </label>
        </fieldset>

        <fieldset>
            <legend>Powadors</legend>
            <div data-ps="powadors">
                <?php foreach ($settings['powas'] as $powador) { ?>
                    <div class="pw-row">
                        <label>ID
                            <input type="number" data-pw-field="id" min="1" step="1" value="<?= htmlspecialchars((string)$powador['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                        </label>
                        <label>Name
                            <input type="text" data-pw-field="name" maxlength="100" value="<?= htmlspecialchars((string)$powador['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                        </label>
                        <label>Color
                            <input type="color" data-pw-field="color" value="#<?= htmlspecialchars(ltrim((string)$powador['color'], '#'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                        </label>
                        <button type="button" data-pw-remove>Remove</button>
                    </div>
                <?php } ?>
            </div>
            <button type="button" data-ps-action="add">Add Powador</button>
        </fieldset>

        <button type="submit" data-ps-action="save">Save settings</button>
        <p data-ps="message" role="status"></p>
    </form>

    <form data-ps="token-form">
        <fieldset>
            <legend>API access tokens</legend>
            <p>Every public API endpoint requires an Authorization: Bearer token. Tokens are stored as hashes and cannot be viewed again after creation.</p>
            <div data-ps="tokens"></div>
            <label>Token label
                <input type="text" data-ps="token-label" maxlength="80" required>
            </label>
            <label>Custom token (optional; leave blank to generate one)
                <input type="password" data-ps="token-value" maxlength="255" pattern="[A-Za-z0-9._~-]{16,255}" autocomplete="new-password">
            </label>
            <p>Custom tokens must be 16-255 letters, numbers, dots, underscores, tildes, or hyphens.</p>
            <label><input type="checkbox" data-ps="token-allow-writes"> Allow writes</label>
            <button type="submit" data-ps-action="create-token">Create token</button>
            <p data-ps="token-message" role="status"></p>
            <div data-ps="token-once" hidden>
                <label>Copy this token now; it will not be shown again.
                    <input type="text" data-ps="new-token" readonly autocomplete="off">
                </label>
            </div>
        </fieldset>
    </form>

    <template id="powasys-powador-template">
        <div class="pw-row">
            <label>ID
                <input type="number" data-pw-field="id" min="1" step="1" required>
            </label>
            <label>Name
                <input type="text" data-pw-field="name" maxlength="100" required>
            </label>
            <label>Color
                <input type="color" data-pw-field="color" value="#0000ff">
            </label>
            <button type="button" data-pw-remove>Remove</button>
        </div>
    </template>

    <style>
        #powasys-manage fieldset { border: 1px solid #bbb; box-sizing: border-box; height: auto; margin: 1rem 0; min-width: 0; padding: 1rem; width: 100%; }
        #powasys-manage label { display: block; margin: .75rem 0; }
        #powasys-manage input { box-sizing: border-box; font: inherit; max-width: 100%; padding: .35rem; }
        #powasys-manage input[type="text"], #powasys-manage input[type="password"], #powasys-manage input[type="number"] { width: 100%; }
        #powasys-manage .pw-row { align-items: end; border-top: 1px solid #ddd; display: grid; gap: .75rem; grid-template-columns: 1fr 2fr 7rem auto; padding: .75rem 0; }
        #powasys-manage .pw-row label { margin: 0; }
        #powasys-manage .api-token-row { align-items: center; border-top: 1px solid #ddd; display: flex; justify-content: space-between; padding: .5rem 0; }
        /* #powasys-manage button { cursor: pointer; font: inherit; margin: .5rem .5rem .5rem 0; padding: .5rem .8rem; } */
        @media (max-width: 600px) { #powasys-manage .pw-row { grid-template-columns: 1fr 1fr; } }
    </style>

    <script>
    (function () {
        <?php manage_core_script('powasys', 'ps'); ?>

        let form      = part('form');
        let powadors  = part('powadors');
        let tokenForm = part('token-form');
        let tokens    = part('tokens');
        let template  = document.getElementById('powasys-powador-template');

        function addPowador(powador) {
            let row = template.content.cloneNode(true);
            row.querySelector('[data-pw-field="id"]').value    = powador ? powador.id : '';
            row.querySelector('[data-pw-field="name"]').value  = powador ? powador.name : '';
            row.querySelector('[data-pw-field="color"]').value = powador ? '#' + powador.color : '#0000ff';
            powadors.appendChild(row);
        }

        function applySettings(response) {
            part('mysqlHost').value = response.mysqlHost;
            part('mysqlName').value = response.mysqlName;
            part('mysqlData').value = response.mysqlData;
            part('password-status').textContent = response.hasMysqlPass ? 'A password is saved.' : 'No password is set.';
            powadors.replaceChildren();
            response.powas.forEach(addPowador);
            renderTokens(response.apiTokens);
        }

        function renderTokens(apiTokens) {
            tokens.replaceChildren();

            if (apiTokens.length === 0) {
                let empty = document.createElement('p');
                empty.textContent = 'No tokens exist. Public API access is disabled until one is created.';
                tokens.appendChild(empty);

                return;
            }

            apiTokens.forEach(function (apiToken) {
                let row = document.createElement('div');
                let label = document.createElement('span');
                let permission = document.createElement('span');
                let revoke = document.createElement('button');

                row.className = 'api-token-row';
                label.textContent = apiToken.label;
                permission.textContent = apiToken.allowWrites ? 'Read/write' : 'Read-only';
                revoke.type = 'button';
                revoke.textContent = 'Revoke';
                revoke.dataset.tokenId = apiToken.id;
                row.append(label, permission, revoke);
                tokens.appendChild(row);
            });
        }

        function setStatus(name, text, good) {
            let status = part('status-' + name);

            status.textContent = text;
            status.className   = good ? 'mg-ok' : 'mg-bad';
        }

        function refreshStatus() {
            return call('status').then(function (response) {
                if (!response.ok) {
                    say(response.error, false);

                    return;
                }

                let php   = response.php;
                let mysql = response.mysql;
                let db    = mysql.connected === true ? 'Connected' : (mysql.error || 'Not checked');

                setStatus('php', php.running ? 'Running (' + php.version + ')' : 'Unavailable', php.running);
                setStatus('mysqli', mysql.extensionLoaded ? 'Loaded' : 'Not loaded', mysql.extensionLoaded);
                setStatus('mysql', db, mysql.connected === true);
            }).catch(function () {
                say('PowaSys status could not be loaded.', false);
            });
        }

        button('add').addEventListener('click', function () {
            addPowador(null);
        });

        powadors.addEventListener('click', function (event) {
            let remove = event.target.closest('[data-pw-remove]');

            if (remove && powadors.contains(remove)) {
                remove.closest('.pw-row').remove();
            }
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();

            let data = {
                mysqlHost:       part('mysqlHost').value,
                mysqlName:       part('mysqlName').value,
                mysqlPass:       part('mysqlPass').value,
                clear_mysqlPass: part('clear_mysqlPass').checked ? '1' : '',
                mysqlData:       part('mysqlData').value
            };

            powadors.querySelectorAll('.pw-row').forEach(function (row, index) {
                data['powador_id[' + index + ']']    = row.querySelector('[data-pw-field="id"]').value;
                data['powador_name[' + index + ']']  = row.querySelector('[data-pw-field="name"]').value;
                data['powador_color[' + index + ']'] = row.querySelector('[data-pw-field="color"]').value;
            });

            button('save').disabled = true;
            say('Saving settings…', true);

            call('save', data).then(function (response) {
                if (!response.ok) {
                    say(response.error, false);

                    return;
                }

                applySettings(response);
                part('mysqlPass').value = '';
                part('clear_mysqlPass').checked = false;
                say('Settings saved.', true);
                refreshStatus();
            }).catch(function () {
                say('PowaSys settings could not be saved.', false);
            }).finally(function () {
                button('save').disabled = false;
            });
        });

        tokenForm.addEventListener('submit', function (event) {
            event.preventDefault();
            button('create-token').disabled = true;

            call('create-token', {
                label:       part('token-label').value,
                token:       part('token-value').value,
                allowWrites: part('token-allow-writes').checked ? '1' : '0'
            }).then(function (response) {
                if (!response.ok) {
                    say(response.error, false, 'token-message');

                    return;
                }

                renderTokens(response.apiTokens);
                part('token-label').value = '';
                part('token-value').value = '';
                part('token-allow-writes').checked = false;
                part('new-token').value = response.token;
                part('token-once').hidden = false;
                say('Token created. Copy it now; it cannot be retrieved later.', true, 'token-message');
            }).catch(function () {
                say('The API token could not be created.', false, 'token-message');
            }).finally(function () {
                button('create-token').disabled = false;
            });
        });

        tokens.addEventListener('click', function (event) {
            let revoke = event.target.closest('[data-token-id]');

            if (!revoke || !tokens.contains(revoke)) {
                return;
            }

            revoke.disabled = true;
            call('revoke-token', { id: revoke.dataset.tokenId }).then(function (response) {
                if (!response.ok) {
                    say(response.error, false, 'token-message');

                    return;
                }

                renderTokens(response.apiTokens);
                part('new-token').value = '';
                part('token-once').hidden = true;
                say('Token revoked.', true, 'token-message');
            }).catch(function () {
                say('The API token could not be revoked.', false, 'token-message');
            });
        });

        call('settings').then(function (response) {
            if (response.ok) {
                renderTokens(response.apiTokens);
            } else {
                say(response.error, false, 'token-message');
            }
        }).catch(function () {
            say('The API token list could not be loaded.', false, 'token-message');
        });

        refreshStatus();
    })();
    </script>
</div>
