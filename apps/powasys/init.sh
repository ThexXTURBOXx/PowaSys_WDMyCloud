#!/bin/sh

# Called upon app installation
    #    1. $UPLOAD_PATH/install.sh $UPLOAD_PATH $INSTALL_PATH
    # -> 2. $INSTALL_PATH/init.sh $INSTALL_PATH
    #    3. $INSTALL_PATH/start.sh $INSTALL_PATH

# Called upon app reinstallation
    #    1. $INSTALL_PATH/stop.sh $INSTALL_PATH
    #    2. $INSTALL_PATH/clean.sh $INSTALL_PATH
    #    3. $INSTALL_PATH/preinst.sh $INSTALL_PATH
    #    4. $INSTALL_PATH/remove.sh $INSTALL_PATH
    #    5. $UPLOAD_PATH/install.sh $UPLOAD_PATH $INSTALL_PATH
    # -> 6. $INSTALL_PATH/init.sh $INSTALL_PATH
    #    7. $INSTALL_PATH/start.sh $INSTALL_PATH

# Load all the useful variables
. "$1/helpers.sh" "$0" "$1"

# ----------------------------------------------------------------------
# Initialisation script: restores the app's web paths and private settings
# ----------------------------------------------------------------------

# Keep database credentials and inverter settings across upgrades and removals.
log "creating persistent settings path: ${APP_PERSISTENT_DATA_PATH}"
mkdir -p "${APP_PERSISTENT_DATA_PATH}" || exit 1
chmod 700 "${APP_PERSISTENT_DATA_PATH}" || exit 1
if [ -f "${APP_PERSISTENT_DATA_PATH}/config.local.php" ]; then
    chmod 600 "${APP_PERSISTENT_DATA_PATH}/config.local.php" || exit 1
fi

# The backend API is served by the NAS's web server.
log "creating web path: ${APP_WEB_PATH}"
mkdir -p "${APP_WEB_PATH}" || exit 1
log "linking web files from: ${APP_PATH}/web/* to: ${APP_WEB_PATH}"
ln -sf "${APP_PATH}"/web/* "${APP_WEB_PATH}/" >> "${LOG}" 2>&1 || exit 1
ln -sf "${APP_PATH}/web/.htaccess" "${APP_WEB_PATH}/.htaccess" >> "${LOG}" 2>&1 || exit 1

# The configuration page and its API only go where nasAdmin requires a NAS login.
log "linking management page from: ${APP_PATH}/manage/* to: ${APP_MANAGE_PATH}"
mkdir -p "${APP_MANAGE_PATH}" || exit 1
# Link public files first: the management page and API must win any same-name collisions (notably index.php).
ln -sf "${APP_PATH}"/web/* "${APP_MANAGE_PATH}/" >> "${LOG}" 2>&1 || exit 1
ln -sf "${APP_PATH}"/manage/* "${APP_MANAGE_PATH}/" >> "${LOG}" 2>&1 || exit 1

# If the Nginx app is installed, refresh its sites so it can serve PowaSys.
if [ -f "${APPS_PATH}/nginx/lib/sites.php" ] && [ -d "${APPS_PATH}/_nginx/sites" ]; then
    php "${APPS_PATH}/nginx/lib/sites.php" generate "${APPS_PATH}/_nginx" \
        && sh "${APPS_PATH}/nginx/nginx_ctl.sh" reload >> "${LOG}" 2>&1 \
        || log "Could not refresh the Nginx app's sites"
fi
