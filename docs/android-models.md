# Android ML Kit model modes

The Android scanner and OCR engines use ML Kit. ML Kit offers two ways to ship
the same APIs and the same Kotlin code:

| `VISION_MLKIT_MODE` | Gradle artifacts | Model location | Approx. APK size impact |
| --- | --- | --- | --- |
| `bundled` (default when unset) | `com.google.mlkit:barcode-scanning:17.3.0`<br>`com.google.mlkit:text-recognition:16.0.1` | Models embedded in the APK | **≈ +6.4 MB** (barcode ≈ 2.4 MB + Latin OCR ≈ 4 MB) |
| `unbundled` | `com.google.android.gms:play-services-mlkit-barcode-scanning:18.3.1`<br>`com.google.android.gms:play-services-mlkit-text-recognition:19.0.1` | Downloaded on demand by Google Play services | **≈ +200 KB** of client libraries |

The Kotlin implementation (`resources/android/*.kt`) and the PHP API are
**identical for both modes**. Both artifact families expose the same
`com.google.mlkit.vision.*` classes, so switching modes is a build-time
dependency and manifest decision only.

## Setting the mode

Set `VISION_MLKIT_MODE` in the Laravel app's `.env` before building the
Android app:

```dotenv
# Default: offline models embedded in the APK
VISION_MLKIT_MODE=bundled

# Or: Google Play services downloads models on first use
# VISION_MLKIT_MODE=unbundled
```

Then rebuild the native app (for example `make android-emulator` or
`php artisan native:build android`). The value is read at build time by the
plugin's `post_compile` hook. Changing `.env` does **not** change an already
built APK; rebuild after changing it.

Accepted values are exactly `bundled` and `unbundled` (case-insensitive,
whitespace trimmed). Leaving the variable unset or blank selects `bundled`.
Any other value fails the build with:

```text
Invalid VISION_MLKIT_MODE value "<value>". Supported values: bundled|unbundled.
```

## What the build hook changes

`nativephp.json` declares a `post_compile` hook:

```json
"hooks": {
    "post_compile": "nativephp:vision:apply-mlkit-mode"
}
```

The command (`HomeSide\Vision\Commands\ApplyMlkitModeCommand`, registered by
`VisionServiceProvider`) runs after NativePHP merges the Android manifest and
writes its dependency block, and before Gradle compiles:

1. Rewrites its own marker-delimited block in
   `android/app/build.gradle.kts`:

   ```kotlin
   // BEGIN homeside-vision-mlkit
   // Managed by homeside/nativephp-vision (VISION_MLKIT_MODE=bundled)
   implementation("com.google.mlkit:barcode-scanning:17.3.0")
   implementation("com.google.mlkit:text-recognition:16.0.1")
   // END homeside-vision-mlkit
   ```

2. In `unbundled` mode, adds this marker-delimited entry before
   `</application>` in `android/app/src/main/AndroidManifest.xml`:

   ```xml
   <!-- BEGIN homeside-vision-mlkit -->
   <meta-data
       android:name="com.google.mlkit.vision.DEPENDENCIES"
       android:value="barcode,ocr" />
   <!-- END homeside-vision-mlkit -->
   ```

   In `bundled` mode the hook removes that block if it was previously written,
   so switching modes back and forth never leaves stale artifacts or
   meta-data behind. The hook is idempotent: running it twice in the same mode
   produces byte-identical files.

The meta-data is owned by the hook's marker block rather than
`nativephp.json` `android.meta_data` because `android.meta_data` is injected
unconditionally in every mode; the hook can include it only for `unbundled`
and cleanly remove it when returning to `bundled`.

## Offline/network behavior

- **`bundled` (default):** fully offline on first use. No Google Play services
  requirement for barcode scanning or Latin OCR. Costs ≈ 6.4 MB of APK size.
- **`unbundled`:** much smaller APK, but requires **Google Play services** on
  the device. The first scan/OCR call downloads the model through Play
  services, so that first use requires network connectivity (or a device that
  already has the model cached). On devices without Google Play services, or
  on an offline first run, detection/recognition cannot work. Inform users in
  the app UI when appropriate.

## Runtime visibility

`Vision::mlkitMode()` reports the mode selected by the current app `.env`
(default `bundled`):

```php
use HomeSide\Vision\Vision;

if (Vision::mlkitMode() === 'unbundled') {
    // First use needs Google Play services and a network download.
}
```

This reads the same `VISION_MLKIT_MODE` value bundled with the app and does
not require any extra native bridge call.

## Dependency notes

- `nativephp.json` declares `androidx.camera:*:1.4.1` and
  `com.google.guava:guava:33.4.0-android` (instead of the standalone
  `com.google.guava:listenablefuture:1.0`). AndroidX pulls in the empty
  `com.google.guava:listenablefuture:9999.0-empty-to-avoid-conflict-with-guava`
  artifact, which wins Gradle conflict resolution and provides no classes.
  Declaring full Guava puts `com.google.common.util.concurrent.ListenableFuture`
  (used by CameraX `ProcessCameraProvider` / `CameraControl` futures) on the
  compile classpath in both modes. Do not replace it with the standalone
  `listenablefuture` artifact.
- CameraX dependencies stay in `nativephp.json`; only the two ML Kit artifacts
  are chosen per mode by the hook.
- iOS is not implemented yet (the manifest is Android-only and no Swift ships),
  so `VISION_MLKIT_MODE` has no iOS effect. When iOS support lands it will use
  AVFoundation and Vision system frameworks in both modes; see
  [ios-implementation.md](ios-implementation.md).
