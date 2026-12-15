# PowaSys

PowaSys is a PHP backend for displaying data from Kaco Powador inverters. The NAS's web server serves the API directly; the package does not run a separate daemon.

## Configuration

Open **Apps → PowaSys** in the NAS dashboard to set the MySQL connection and the inverter IDs, names, and colors. The saved settings are stored in `Nas_Prog/_powasys/config.local.php`, with the directory restricted to root and the file set to mode `600`. The password field is blank when opened: leaving it blank keeps the current password, while **Clear the saved password** removes it.

The configuration page and its JSON API are restricted to NAS administrators by the shared management helpers. The public PHP endpoints are served from `/powasys/`; the Nginx app can publish that path using `nginx.json`.

All public API endpoints require an `Authorization: Bearer <token>` header. Create a custom token or generate one in the PowaSys configuration panel, then copy it when shown: it is stored as a SHA-256 hash and cannot be retrieved later. Revoke tokens from the same panel. Each token can be read-only or allow writes; only the insert endpoint requires the latter.

`POST /powasys/insert/` accepts one JSON entry and inserts it into `entries`. Include exactly one of `time` (`YYYY-MM-DD HH:MM:SS`) or `offset` (a non-negative integer number of seconds subtracted from the database server's current time). Also include `powadorId` (a configured ID), `state` (string or integer), and numeric `genVoltage`, `genCurrent`, `genPower`, `netVoltage`, `netCurrent`, `netPower`, and `temperature` fields. Send `Content-Type: application/json`; a successful insert returns HTTP 201 and the inserted row ID.

`init.sh` creates the private settings directory, restores the web links and permissions at boot, and keeps settings across upgrades and removals. There is no background process to start or stop.

The shared package test checks lifecycle behavior; `tests/common/run.sh powasys --php both` also tests configuration, validation, and password handling.
