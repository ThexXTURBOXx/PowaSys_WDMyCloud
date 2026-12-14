#!/bin/bash
. '../build_helpers.sh'

# PowaSys is served by the NAS's PHP web server, so its package has no architecture-specific binaries.
declare -A MODELS
MODELS[amd64]='MyCloudPR4100 MyCloudPR2100 WDMyCloudDL4100 WDMyCloudDL2100'
MODELS[armhf]='WDCloud WDMyCloud WDMyCloudMirror WDMyCloudEX4100 WDMyCloudEX2100 MyCloudEX2Ultra'

for ARCH in "${!MODELS[@]}"; do
    models_wanted ${MODELS[${ARCH}]} || continue

    build ${MODELS[${ARCH}]} ${ARCH}
done

# Cleanup
. '../build_helpers.sh'
