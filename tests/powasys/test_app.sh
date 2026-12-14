#!/bin/sh
# PowaSys from its package (tests/common/nas.sh): its admin-only settings API, validation, protected credentials, and
# removal keeping the settings.
. /t/common/nas.sh powasys

install_app
page_up powasys
[ "$(stat -c '%U %a' "$D")" = 'root 700' ] \
    && [ ! -f "$D/config.local.php" ] \
    && pass 'fresh private settings directory created without a config file' || fail "settings directory: $(ls -ld "$D")"

S=$(get status)
[ "$(echo "$S" | j '$d["php"]["running"]')" = true ] \
    && [ -n "$(echo "$S" | j '$d["php"]["version"]')" ] \
    && [ "$(echo "$S" | j 'is_bool($d["mysql"]["extensionLoaded"])')" = true ] \
    && [ "$(echo "$S" | j '$d["mysql"]["extensionLoaded"] ? is_bool($d["mysql"]["connected"]) : $d["mysql"]["connected"] === null')" = true ] \
    && pass 'status API reports PHP and MySQL connection health' || fail "status: $S"

# A public index with the same name must not replace the NAS configuration page.
printf '%s\n' '<?php echo "public index"; ?>' > "$P/powasys/web/index.php"
sh "$P/powasys/init.sh" "$P/powasys" > /tmp/init.log 2>&1
page_up powasys
PAGE_HTML=$(curl -s -H "$CK" "$PAGE/index.php")
echo "$PAGE_HTML" | grep -q '<h2>PowaSys configuration</h2>' \
    && pass 'management index is the configuration page' || fail 'management index was replaced by a web file'
echo "$PAGE_HTML" | grep -q 'data-ps="mysqlHost" value="localhost"' \
    && echo "$PAGE_HTML" | grep -q 'data-pw-field="name" maxlength="100" value="Powador 1"' \
    && echo "$PAGE_HTML" | grep -q 'data-ps="status-php"' \
    && pass 'configuration values and runtime status render in the panel' || fail 'configuration panel is missing its initial values or status'

S=$(get settings)
[ "$(echo "$S" | j '$d["mysqlHost"]')" = '"localhost"' ] \
    && [ "$(echo "$S" | j '$d["hasMysqlPass"]')" = false ] \
    && [ "$(echo "$S" | j 'isset($d["mysqlPass"])')" = false ] \
    && [ "$(echo "$S" | j '$d["powas"][0]["id"]')" = 1 ] \
    && pass 'settings API returns the fresh defaults without a password' || fail "settings: $S"

save_settings() {
    password=$1
    clear=$2
    second_id=${3:-11}
    post save \
        -d mysqlHost=db.example.test \
        -d mysqlName=powasys_user \
        --data-urlencode "mysqlPass=${password}" \
        -d "clear_mysqlPass=${clear:+1}" \
        -d mysqlData=powasys \
        -d 'powador_id[0]=10' \
        -d 'powador_name[0]=Roof inverter' \
        --data-urlencode 'powador_color[0]=#123abc' \
        -d "powador_id[1]=${second_id}" \
        -d 'powador_name[1]=Garage inverter' \
        --data-urlencode 'powador_color[1]=#abcdef'
}

R=$(save_settings 'new-secret' '')
[ "$(echo "$R" | j '$d["ok"]')" = true ] \
    && [ "$(echo "$R" | j '$d["mysqlHost"]')" = '"db.example.test"' ] \
    && [ "$(echo "$R" | j '$d["hasMysqlPass"]')" = true ] \
    && [ "$(echo "$R" | j '$d["powas"][1]["id"]')" = 11 ] \
    && [ "$(stat -c '%a' "$D/config.local.php")" = 600 ] \
    && php -r '$s=require $argv[1]; exit($s["mysqlPass"] === "new-secret" && $s["powas"][1]["id"] === 11 ? 0 : 1);' "$D/config.local.php" \
    && pass 'valid database and Powador settings saved securely' || fail "save: $R"
PAGE_HTML=$(curl -s -H "$CK" "$PAGE/index.php")
echo "$PAGE_HTML" | grep -q 'data-ps="mysqlHost" value="db.example.test"' \
    && echo "$PAGE_HTML" | grep -q 'data-pw-field="name" maxlength="100" value="Roof inverter"' \
    && echo "$PAGE_HTML" | grep -q 'data-pw-field="id" min="1" step="1" value="11"' \
    && pass 'saved settings are prefilled when the panel reloads' || fail 'saved settings are missing from the configuration panel'

R=$(save_settings '' '')
[ "$(echo "$R" | j '$d["ok"]')" = true ] \
    && php -r '$s=require $argv[1]; exit($s["mysqlPass"] === "new-secret" ? 0 : 1);' "$D/config.local.php" \
    && pass 'blank password keeps the existing credential' || fail "keep password: $R"

R=$(save_settings '' yes)
[ "$(echo "$R" | j '$d["ok"]')" = true ] \
    && php -r '$s=require $argv[1]; exit($s["mysqlPass"] === "" ? 0 : 1);' "$D/config.local.php" \
    && pass 'explicit clear removes the saved credential' || fail "clear password: $R"

R=$(save_settings 'should-not-save' '' 10)
[ "$(echo "$R" | j '$d["ok"]')" = false ] \
    && php -r '$s=require $argv[1]; exit($s["mysqlPass"] === "" ? 0 : 1);' "$D/config.local.php" \
    && pass 'duplicate Powador IDs are rejected without changing settings' || fail "duplicate ID: $R"

finish_app
