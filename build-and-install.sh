#!/bin/bash
# Build and install the Android Kiosk app
# Usage: ./build-and-install.sh

set -e

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
ANDROID_DIR="$SCRIPT_DIR/android-kiosk"

export ANDROID_HOME="$HOME/Library/Android/sdk"
export JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home"

echo "🔨 Building Android app..."
cd "$ANDROID_DIR"
./gradlew assembleDebug

echo ""
echo "📦 Copying APK to public/downloads/..."
mkdir -p "$SCRIPT_DIR/public/downloads"
cp app/build/outputs/apk/debug/app-debug.apk "$SCRIPT_DIR/public/downloads/widelyhr-kiosk-app.apk"
echo "   → public/downloads/widelyhr-kiosk-app.apk"

echo ""
echo "📱 Installing on device..."
"$ANDROID_HOME/platform-tools/adb" install -r app/build/outputs/apk/debug/app-debug.apk

echo ""
echo "🔌 Setting up port forwarding (adb reverse)..."
"$ANDROID_HOME/platform-tools/adb" reverse tcp:8000 tcp:8000 2>/dev/null || echo "  (connect device via USB first)"

echo ""
echo "✅ Done! App installed and ready."
echo "   Server URL: http://localhost:8000"
