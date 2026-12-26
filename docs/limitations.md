# Limitations

## Android engine size and model modes

By default (`VISION_MLKIT_MODE=bundled`, also used when unset) the plugin
embeds the ML Kit models in the APK for fully offline use:

- `com.google.mlkit:barcode-scanning:17.3.0` — roughly **2.4 MB**.
- `com.google.mlkit:text-recognition:16.0.1` — bundled Latin model, roughly
  **4 MB**.

Expect roughly **6.4 MB** of additional APK size on Android. No Play Services
download is required when bundled.

Alternatively set `VISION_MLKIT_MODE=unbundled` to use the Google Play
services on-demand artifacts (`play-services-mlkit-barcode-scanning:18.3.1` and
`play-services-mlkit-text-recognition:19.0.1`): roughly **+200 KB** of client
libraries, but requires Google Play services and a model download on first use
(so an offline first run or a device without GMS cannot scan/OCR). The Kotlin
code is identical in both modes. See
[android-models.md](android-models.md) for details.

## iOS support is pending

iOS is **not implemented** in this package: `nativephp.json` declares
`platforms: ["android"]`, no Swift code ships under `resources/ios/`, and an iOS
build does not compile this plugin. The full contract for a future iOS
implementation (manifest fields, bridge functions, events, AVFoundation/Vision
mapping, permissions and verification checklist) is in
[ios-implementation.md](ios-implementation.md). When implemented as planned, it
will use system frameworks (AVFoundation and Vision) and add no third-party
package or pod.

## Platform minimums

- **Android API 23+** (`android.min_version: 23`), plus the runtime
  `android.permission.CAMERA` permission declared by the manifest.
- **iOS 13.0+** is kept as manifest contract metadata (`ios.min_version:
  "13.0"`) for the pending iOS implementation; no iOS code is compiled today.

## iOS simulator (future implementation)

The iOS simulator has no camera. When iOS support lands, `Vision::scan()` cannot
capture live video there and must report `ScanFailed` with reason
`CAMERA_UNAVAILABLE`. `Vision::scanImage()` and `Vision::recognizeText()` must
work with image files on the simulator. Live scanner testing requires a real
device (or macOS/Xcode); see [ios-implementation.md](ios-implementation.md).

## Format availability

- `gs1_databar` is reserved as the **iOS-only** extra (future iOS
  implementation) and is not included when `all` is requested. On Android it is
  ignored.
- Under the documented iOS contract, UPC-A is reported as `ean13` on iOS;
  Android reports `upca`.
- The planned iOS live capture uses AVFoundation metadata types; image-based
  scanning uses Vision `VNDetectBarcodesRequest`. Symbology coverage is limited
  to the matrix in [platform-formats.md](platform-formats.md) (micro QR / micro
  PDF417 are not part of the canonical token set).

## OCR language lists

- Android ships the bundled **Latin** ML Kit text-recognition model. It covers
  Latin-script languages (Spanish, English, French, German, Italian,
  Portuguese, etc.). Non-Latin scripts (Chinese, Japanese, Korean, Devanagari,
  etc.) are **not** bundled and would require additional ML Kit model
  dependencies, which this plugin does not declare. Note that the bundled Latin
  ML Kit recognizer accepts `languages` and `languageCorrection` in the payload
  but does not apply per-request values on Android.
- The planned iOS implementation will use `VNRecognizeTextRequest` with the
  accurate recognition level (iOS 13+), pass `languages` as
  `recognitionLanguages`, and set `usesLanguageCorrection` from
  `languageCorrection`. See [ios-implementation.md](ios-implementation.md).
  Language codes should be BCP-47-ish codes such as `es`, `en`, `fr`;
  unsupported codes may be ignored or fall back to the system default.
- `languages` must be a non-empty array of non-empty strings; an empty list
  throws `VisionException(INVALID_ARGUMENTS)`.
- `languageCorrection` defaults to `false` and is forwarded to the native
  recognizer.

## API constraints

- `scanImage()` and `recognizeText()` require an existing **local** file path.
  Remote URLs are not downloaded; missing files throw
  `VisionException(FILE_NOT_FOUND)`.
- Only one Vision operation (live scan, image scan or OCR) is active at a time.
  A concurrent `Vision::scan()` / `scanImage()` request fails with
  `ScanFailed(BUSY)`; a concurrent `recognizeText()` request fails with
  `RecognitionFailed(BUSY)`.
- Results are delivered only through events; bridge calls return no scan/OCR
  data. In dev/CLI contexts without `nativephp_call()`, calls are no-ops after
  argument validation.
- Image decode failures are reported as `UNREADABLE_IMAGE` (scanImage via
  `ScanFailed`, OCR via `RecognitionFailed`).
- The plugin does not depend on the paid `nativephp/mobile-scanner`; it is
  MIT-licensed and uses free native engines.
