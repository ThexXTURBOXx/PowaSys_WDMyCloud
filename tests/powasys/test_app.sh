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

for endpoint in get powas 24h interval insert; do
    [ "$(code "$PAGE/$endpoint/")" = 401 ] \
        && pass "$endpoint API refuses access without a token" || fail "$endpoint API was not protected"
done

R=$(post create-token -d label=integration-test)
API_TOKEN=$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN), true); echo $d["token"] ?? "";')
[ "$(echo "$R" | j '$d["ok"]')" = true ] \
    && [ "${#API_TOKEN}" = 64 ] \
    && php -r '$s=require $argv[1]; exit(count($s["apiTokens"]) === 1 && $s["apiTokens"][0]["hash"] === hash("sha256", $argv[2]) && $s["apiTokens"][0]["allowWrites"] === false ? 0 : 1);' "$D/config.local.php" "$API_TOKEN" \
    && [ "$(echo "$(get settings)" | j 'isset($d["apiTokens"][0]["hash"]) || isset($d["token"])')" = false ] \
    && [ "$(code -H 'Authorization: Bearer invalid' "$PAGE/powas/")" = 401 ] \
    && [ "$(code -H "Authorization: Bearer $API_TOKEN" "$PAGE/powas/")" = 200 ] \
    && [ "$(code -H "Authorization: Bearer $API_TOKEN" -H 'Content-Type: application/json' -X POST -d '{}' "$PAGE/insert/")" = 403 ] \
    && pass 'generated tokens are shown once, stored as hashes, and authorize API access' || fail "create token: $R"

php -r '$s=require $argv[1]; unset($s["apiTokens"][0]["allowWrites"]); file_put_contents($argv[1], "<?php\nreturn ".var_export($s, true).";\n");' "$D/config.local.php"
[ "$(echo "$(get settings)" | j '$d["apiTokens"][0]["allowWrites"]')" = false ] \
    && pass 'legacy tokens default to read-only permission' || fail 'legacy token permissions were not safely migrated'

R=$(post create-token -d label=write-enabled -d allowWrites=1)
WRITE_TOKEN=$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN), true); echo $d["token"] ?? "";')
WRITE_GET_STATUS=$(code -H "Authorization: Bearer $WRITE_TOKEN" "$PAGE/insert/")
WRITE_BAD_JSON_STATUS=$(code -H "Authorization: Bearer $WRITE_TOKEN" -H 'Content-Type: application/json' -X POST -d '{' "$PAGE/insert/")
WRITE_BAD_ID_RESPONSE=$(curl -s -w '\n%{http_code}' -H "Authorization: Bearer $WRITE_TOKEN" -H 'Content-Type: application/json' -X POST -d '{"time":"2026-01-01 00:00:00","powadorId":999,"state":"ready","genVoltage":1,"genCurrent":1,"genPower":1,"netVoltage":1,"netCurrent":1,"netPower":1,"temperature":1}' "$PAGE/insert/")
WRITE_BAD_ID_STATUS=${WRITE_BAD_ID_RESPONSE##*$'\n'}
WRITE_OFFSET_RESPONSE=$(curl -s -w '\n%{http_code}' -H "Authorization: Bearer $WRITE_TOKEN" -H 'Content-Type: application/json' -X POST -d '{"offset":3600,"powadorId":999,"state":"ready","genVoltage":1,"genCurrent":1,"genPower":1,"netVoltage":1,"netCurrent":1,"netPower":1,"temperature":1}' "$PAGE/insert/")
WRITE_OFFSET_STATUS=${WRITE_OFFSET_RESPONSE##*$'\n'}
WRITE_BOTH_TIME_STATUS=$(code -H "Authorization: Bearer $WRITE_TOKEN" -H 'Content-Type: application/json' -X POST -d '{"time":"2026-01-01 00:00:00","offset":3600,"powadorId":1,"state":"ready","genVoltage":1,"genCurrent":1,"genPower":1,"netVoltage":1,"netCurrent":1,"netPower":1,"temperature":1}' "$PAGE/insert/")
WRITE_NEGATIVE_OFFSET_STATUS=$(code -H "Authorization: Bearer $WRITE_TOKEN" -H 'Content-Type: application/json' -X POST -d '{"offset":-1,"powadorId":1,"state":"ready","genVoltage":1,"genCurrent":1,"genPower":1,"netVoltage":1,"netCurrent":1,"netPower":1,"temperature":1}' "$PAGE/insert/")
READONLY_WRITE_RESULT=$(php -r '$_SERVER["REQUEST_METHOD"]="GET"; $_SERVER["HTTP_AUTHORIZATION"]="Bearer ".$argv[2]; require $argv[1]; powasys_require_api_token(true); echo "allowed";' "$P/powasys/web/api_auth.php" "$API_TOKEN")
WRITE_ALLOWED_RESULT=$(php -r '$_SERVER["REQUEST_METHOD"]="GET"; $_SERVER["HTTP_AUTHORIZATION"]="Bearer ".$argv[2]; require $argv[1]; powasys_require_api_token(true); echo "allowed";' "$P/powasys/web/api_auth.php" "$WRITE_TOKEN")
[ "$(echo "$R" | j '$d["ok"]')" = true ] \
    && php -r '$s=require $argv[1]; exit(count($s["apiTokens"]) === 2 && $s["apiTokens"][1]["allowWrites"] === true ? 0 : 1);' "$D/config.local.php" \
    && [ "$WRITE_GET_STATUS" = 405 ] \
    && [ "$WRITE_BAD_JSON_STATUS" = 400 ] \
    && [ "$WRITE_BAD_ID_STATUS" = 400 ] \
    && [ "$WRITE_OFFSET_STATUS" = 400 ] \
    && [ "${WRITE_OFFSET_RESPONSE%$'\n'*}" = '{"error":"powadorId must identify a configured Powador."}' ] \
    && [ "$WRITE_BOTH_TIME_STATUS" = 400 ] \
    && [ "$WRITE_NEGATIVE_OFFSET_STATUS" = 400 ] \
    && [ "$READONLY_WRITE_RESULT" = '{"error":"This token does not allow write access."}' ] \
    && [ "$WRITE_ALLOWED_RESULT" = 'allowed' ] \
    && pass 'write access is independently configurable and enforced by the token guard' || fail "insert: HTTP $WRITE_GET_STATUS/$WRITE_BAD_JSON_STATUS/$WRITE_BAD_ID_STATUS/$WRITE_OFFSET_STATUS/$WRITE_BOTH_TIME_STATUS/$WRITE_NEGATIVE_OFFSET_STATUS; offset response ${WRITE_OFFSET_RESPONSE%$'\n'*}; guard $READONLY_WRITE_RESULT/$WRITE_ALLOWED_RESULT"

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
    && php -r '$s=require $argv[1]; exit($s["mysqlPass"] === "new-secret" && $s["powas"][1]["id"] === 11 && count($s["apiTokens"]) === 2 ? 0 : 1);' "$D/config.local.php" \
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

TOKEN_ID=$(echo "$(get settings)" | php -r '$d=json_decode(stream_get_contents(STDIN), true); echo $d["apiTokens"][0]["id"] ?? "";')
R=$(post revoke-token -d "id=$TOKEN_ID")
[ "$(echo "$R" | j '$d["ok"]')" = true ] \
    && [ "$(code -H "Authorization: Bearer $API_TOKEN" "$PAGE/powas/")" = 401 ] \
    && [ "$(code -H "Authorization: Bearer $WRITE_TOKEN" "$PAGE/powas/")" = 200 ] \
    && pass 'revoking a token only removes that token access' || fail "revoke token: $R"

WRITE_TOKEN_ID=$(echo "$(get settings)" | php -r '$d=json_decode(stream_get_contents(STDIN), true); echo $d["apiTokens"][0]["id"] ?? "";')
R=$(post revoke-token -d "id=$WRITE_TOKEN_ID")
[ "$(echo "$R" | j '$d["ok"]')" = true ] \
    && [ "$(code -H "Authorization: Bearer $WRITE_TOKEN" "$PAGE/powas/")" = 401 ] \
    && pass 'revoking the write-enabled token immediately removes access' || fail "revoke write token: $R"

R=$(save_settings 'should-not-save' '' 10)
[ "$(echo "$R" | j '$d["ok"]')" = false ] \
    && php -r '$s=require $argv[1]; exit($s["mysqlPass"] === "" ? 0 : 1);' "$D/config.local.php" \
    && pass 'duplicate Powador IDs are rejected without changing settings' || fail "duplicate ID: $R"

finish_app
