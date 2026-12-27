#!/bin/sh
# Drives the app through its typical use on a connected iPhone (the ReviewWalkthrough UI test) for the
# screen recording App Review asks for. The iPhone must be unlocked, on the latest iOS, with Developer Mode
# on; keep it awake until the script ends (about three minutes).
#
#   ios/scripts/review-recording.sh              # records from the Mac into ios/build/review-recording.mp4
#   MANUAL=1 ios/scripts/review-recording.sh     # start Screen Recording on the iPhone first; the script waits
#                                                # 15 seconds, drives the app, and you stop the recording after
#   ios/scripts/review-recording.sh <udid>       # a particular iPhone
#
# Recording from the Mac needs a recent iOS; on older versions devicectl says the capability is not
# supported, and MANUAL=1 is the way. Afterwards the Release build is put back and the test runner removed.
set -eu

cd "$(dirname "$0")/.."

UDID="${1:-$(xcrun devicectl list devices --json-output - 2>/dev/null | python3 -c '
import json, sys
devices = json.load(sys.stdin)["result"]["devices"]
phones = [d for d in devices if d["hardwareProperties"].get("reality") == "physical" and d["hardwareProperties"].get("deviceType") == "iPhone"]
print(phones[0]["hardwareProperties"]["udid"] if phones else "")
')}"

if [ -z "$UDID" ]; then
    echo "No iPhone is connected." >&2
    exit 1
fi

OUT="$(pwd)/build/review-recording.mp4"
RUNNER="io.businesspress.vat.uitests.xctrunner"
xcodegen generate >/dev/null
rm -rf build/review.xcresult "$OUT"

xcodebuild -project EUVATInfo.xcodeproj -scheme EUVATInfo -destination "platform=iOS,id=$UDID" \
    -derivedDataPath build/review -allowProvisioningUpdates -quiet build-for-testing

if [ "${MANUAL:-0}" = 1 ]; then
    echo "Start Screen Recording on the iPhone now. The walkthrough begins in 15 seconds."
    sleep 15
else
    # A fixed duration, because a background job in a script ignores Ctrl-C and could not be stopped early.
    xcrun devicectl device capture screen-record --device "$UDID" --destination "$OUT" --duration 200 >build/review-recorder.log 2>&1 &
    RECORDER=$!
    sleep 4

    if ! kill -0 "$RECORDER" 2>/dev/null; then
        grep -i "error" build/review-recorder.log >&2 || cat build/review-recorder.log >&2
        echo "Recording from the Mac failed. Run again with MANUAL=1 and record on the iPhone." >&2
        exit 1
    fi
fi

TEST_RUNNER_REVIEW_WALKTHROUGH=1 xcodebuild -project EUVATInfo.xcodeproj -scheme EUVATInfo \
    -destination "platform=iOS,id=$UDID" -derivedDataPath build/review -resultBundlePath build/review.xcresult \
    -only-testing:EUVATInfoUITests/ReviewWalkthrough/testTypicalUse -quiet test-without-building || STATUS=$?

if [ "${MANUAL:-0}" = 1 ]; then
    echo "The walkthrough is over: stop the recording on the iPhone."
else
    echo "Waiting for the recording to finish…"
    wait "$RECORDER" 2>/dev/null || true
    [ -f "$OUT" ] && echo "Recorded $OUT" || echo "No recording was saved; see build/review-recorder.log." >&2
fi

# Leave the phone as it was: the Release build, and no test runner.
xcrun devicectl device uninstall app --device "$UDID" "$RUNNER" >/dev/null 2>&1 || true
xcodebuild -project EUVATInfo.xcodeproj -scheme EUVATInfo -configuration Release -destination 'generic/platform=iOS' \
    -derivedDataPath build/device -allowProvisioningUpdates -quiet build
xcrun devicectl device install app --device "$UDID" build/device/Build/Products/Release-iphoneos/EUVATInfo.app >/dev/null

exit "${STATUS:-0}"
