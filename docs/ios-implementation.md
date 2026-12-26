# iOS implementation handoff

This package is **Android-only** today. `nativephp.json` declares
`"platforms": ["android"]`, no Swift sources ship under `resources/ios/`, and an
iOS build does not compile this plugin. The PHP API, the six event classes and
the event payload shapes are already platform-neutral, so adding iOS should not
change anything under `src/` or the public contract tested in `tests/`.

A draft Swift implementation existed in commit `2c4db5a` on `develop` (the
`AVFoundation` + `Vision` work from T3). It was never compiled or verified on a
Mac, and it was removed from the published package so no untested native code
ships. It can be used as a starting point only after review against this
document.

This document is the complete contract for an implementer with macOS + Xcode.
It mirrors the Android behaviour implemented under `resources/android/`.

## 1. Manifest fields to add back

When the Swift implementation is ready and verified, restore the iOS
declaration in `nativephp.json`:

```json
{
    "platforms": [
        "android",
        "ios"
    ],
    "bridge_functions": [
        {
            "name": "Vision.Scan",
            "android": "cloud.homeside.vision.VisionFunctions.Scan",
            "ios": "VisionFunctions.Scan",
            "description": "Open the live camera scanner for barcodes and QR codes"
        },
        {
            "name": "Vision.ScanImage",
            "android": "cloud.homeside.vision.VisionFunctions.ScanImage",
            "ios": "VisionFunctions.ScanImage",
            "description": "Detect barcodes and QR codes in a local image file"
        },
        {
            "name": "Vision.RecognizeText",
            "android": "cloud.homeside.vision.VisionFunctions.RecognizeText",
            "ios": "VisionFunctions.RecognizeText",
            "description": "Run offline OCR on a local image file"
        },
        {
            "name": "Vision.Cancel",
            "android": "cloud.homeside.vision.VisionFunctions.Cancel",
            "ios": "VisionFunctions.Cancel",
            "description": "Cancel the active live scan session"
        }
    ],
    "ios": {
        "min_version": "13.0",
        "info_plist": {
            "NSCameraUsageDescription": "This app uses the camera to scan barcodes and QR codes and to analyze photos."
        }
    }
}
```

Current state (while Android-only): `platforms` is `["android"]`, the bridge
functions have no `ios` key, and `ios.min_version` plus
`ios.info_plist.NSCameraUsageDescription` remain as contract metadata.
`native:plugin:validate` requires `ios.min_version` even for an Android-only
plugin, which is why it is kept.

- No pods and no Swift packages are needed in either state: iOS will use only
  system frameworks (`AVFoundation`, `Vision`, `UIKit`, `ImageIO`,
  `Foundation`). Do not add `ios.dependencies.swift_packages` or
  `ios.dependencies.pods`.
- `NSCameraUsageDescription` is merged into the host app's Info.plist by
  `IOSPluginCompiler::mergeInfoPlistEntries()`. Keep the string mentioning the
  camera; the app can override it in `config/nativephp.php`.
- The `ios` bridge values are class names resolved by
  `IOSPluginCompiler::generateBridgeFunctionRegistration()` into
  `registry.register("Vision.Scan", function: VisionFunctions.Scan())` (and so
  on). They must match real Swift types in `resources/ios/`.

## 2. Swift file layout and `SwiftSourceFilter`

Put the Swift files directly in `resources/ios/` (for example
`VisionFunctions.swift`, `VisionFormats.swift`, `VisionEvents.swift`,
`VisionScannerManager.swift`, `VisionScannerViewController.swift`,
`VisionImageAnalyzer.swift`). NativePHP supports both flat `resources/ios/` and
nested `resources/ios/Sources/`.

Every copyable `.swift` file is copied into the host app's synchronized
`NativePHP` group, which means Xcode compiles all of them into the app target —
there is no per-file opt-out. `Native\Mobile\Plugins\SwiftSourceFilter` skips:

- `Package.swift` at the source root or anywhere else (SwiftPM manifests import
  `PackageDescription`, which an app target does not have).
- Anything under a directory named `Tests/` (imports `XCTest`/`Testing`).
- Anything under a dot-directory (`.build`, `.swiftpm`, `.git`, …).
- A nested directory containing a `Package.swift` — treated as an embedded Swift
  package, its whole subtree is skipped.

`ios.sources` in the manifest is an optional explicit allow-list relative to
`resources/ios/` and is authoritative when present. For this plugin, keep the
sources flat and avoid shipping `Package.swift` or `Tests/` under
`resources/ios/`; `resources/ios/README.md` is not a `.swift` file and is
ignored by the compiler.

The Android model-mode hook (`nativephp:vision:apply-mlkit-mode`) runs for every
plugin on every build, but it already no-ops for `--platform=ios`. Do not add an
iOS model mode: AVFoundation and Vision are system frameworks.

## 3. Bridge functions and parameters

All calls are fire-and-forget: `execute(parameters:)` returns an empty
dictionary `[:]`, and every result/error is delivered asynchronously as an
event. Match the signature style used by
`vendor/nativephp/mobile-camera/resources/ios/CameraFunctions.swift`:

```swift
enum VisionFunctions {
    class Scan: BridgeFunction {
        func execute(parameters: [String: Any]) throws -> [String: Any] {
            // ...
            return [:]
        }
    }
    // ScanImage, RecognizeText, Cancel follow the same shape.
}
```

`BridgeFunction` comes from the NativePHP host app runtime; do not define it.

### `Vision.Scan` → `VisionFunctions.Scan`

Parameters (`{...}` JSON from PHP, decoded as `[String: Any]`):

```json
{
    "id": "scan-1",
    "formats": ["qr", "ean13"],
    "continuous": true,
    "torch": false,
    "prompt": "Scan a barcode"
}
```

- `id` optional string — correlation id echoed in every event; PHP normally
  generates one.
- `formats` array of canonical tokens; missing or `["all"]` means all 13
  cross-platform formats (never `gs1_databar`).
- `continuous` bool, default `false`.
- `torch` bool, default `false` (start with torch on if the device supports it).
- `prompt` optional string shown over the preview.

Events: `CodeScanned` once per recognized code (when `continuous=false`, emit
all codes found in that frame, then finish), `ScanCancelled` when the user
closes/cancels or when a non-continuous scan finishes, and `ScanFailed` with
reason `CAMERA_PERMISSION_DENIED`, `CAMERA_UNAVAILABLE`, `BUSY` or `ERROR`.

### `Vision.ScanImage` → `VisionFunctions.ScanImage`

Parameters:

```json
{"id": "image-1", "path": "/abs/path/photo.jpg", "formats": ["all"]}
```

- `id` string correlation id.
- `path` local image file path.
- `formats` array of canonical tokens (defaults to all cross-platform formats).

Events: `CodesDetected` with every code found (`codes` is an empty array when
none are found), or `ScanFailed` with reason `FILE_NOT_FOUND`,
`UNREADABLE_IMAGE`, `BUSY` or `ERROR`. Blank/missing/non-regular path →
`FILE_NOT_FOUND`; existing file that cannot be read or decoded →
`UNREADABLE_IMAGE`; another Vision operation already active → `BUSY`.

### `Vision.RecognizeText` → `VisionFunctions.RecognizeText`

Parameters:

```json
{
    "id": "ocr-1",
    "path": "/abs/path/receipt.jpg",
    "languages": ["es", "en"],
    "languageCorrection": false
}
```

- `id` string correlation id.
- `path` local image file path.
- `languages` list of language codes; pass to `VNRecognizeTextRequest.recognitionLanguages`
  when non-empty.
- `languageCorrection` bool; set `VNRecognizeTextRequest.usesLanguageCorrection`.

Events: `TextRecognized` or `RecognitionFailed` with reason `FILE_NOT_FOUND`,
`UNREADABLE_IMAGE`, `BUSY` or `ERROR` (same file/lock mapping as `ScanImage`).

### `Vision.Cancel` → `VisionFunctions.Cancel`

Parameters: `{}` or `{"id": "scan-1"}`.

Cancels the active live scan session. When `id` is supplied, only cancel when it
matches the active session's correlation id; a mismatched id or no active live
session is a no-op. If the scan is waiting for permission or presentation,
release the busy gate and emit `ScanCancelled` for that id. No direct result is
returned.

## 4. Event FQCNs, payloads and dispatch mechanism

Emit events with NativePHP's host bridge, on the main thread, exactly as
`mobile-camera` does:

```swift
let eventClass = "HomeSide\\Vision\\Events\\CodeScanned"
let payload: [String: Any] = ["id": id ?? NSNull(), "data": data, "format": format]

if Thread.isMainThread {
    _ = LaravelBridge.shared.send?(eventClass, payload)
} else {
    DispatchQueue.main.async {
        _ = LaravelBridge.shared.send?(eventClass, payload)
    }
}
```

`LaravelBridge` is provided by the NativePHP app target (do not redefine it).
The PHP classes implement `Native\Mobile\Events\Contracts\DispatchableFromNative`,
so the same event names work in WebView and Edge/PHP modes. Always send on the
main thread and include JSON-serializable values; include the `id` key with
`NSNull()` when it was omitted (PHP accepts a nullable id).

| Event FQCN | Payload | When |
| --- | --- | --- |
| `HomeSide\Vision\Events\CodeScanned` | `{id, data, format}` | Each barcode/QR code during a live scan |
| `HomeSide\Vision\Events\CodesDetected` | `{id, path, codes: [{data, format}]}` | `scanImage` finished (empty `codes` if none) |
| `HomeSide\Vision\Events\ScanCancelled` | `{id}` | User cancelled/closed, non-continuous scan finished, or `Vision.Cancel` |
| `HomeSide\Vision\Events\ScanFailed` | `{id, reason}` | Live/image failure |
| `HomeSide\Vision\Events\TextRecognized` | `{id, path, text, lines: [{text, box: {x, y, width, height}}], width, height}` | OCR success |
| `HomeSide\Vision\Events\RecognitionFailed` | `{id, reason}` | OCR failure |

Reason codes:

- `ScanFailed`: `CAMERA_PERMISSION_DENIED`, `CAMERA_UNAVAILABLE`, `BUSY`,
  `FILE_NOT_FOUND`, `UNREADABLE_IMAGE`, `ERROR`.
- `RecognitionFailed`: `FILE_NOT_FOUND`, `UNREADABLE_IMAGE`, `BUSY`, `ERROR`.

`TextRecognized` details:

- `text` is the recognized lines joined with `"\n"`.
- Each line has its own `text` and `box` in **image pixel coordinates** with
  origin at the top-left: `x = normalizedBox.minX * width`,
  `y = (1 - normalizedBox.maxY) * height`, `width = normalizedBox.width * pixelWidth`,
  `height = normalizedBox.height * pixelHeight`.
- `width` and `height` are the oriented image pixel dimensions. Account for
  `UIImage.imageOrientation` via `CGImagePropertyOrientation`; swap width/height
  for rotated orientations.

## 5. AVFoundation / Vision mapping

Canonical tokens come from `VisionBridge::FORMATS` and must stay identical in
PHP, Kotlin and Swift. `all` expands to the 13 cross-platform tokens and never
includes `gs1_databar`.

| Canonical token | AVFoundation `AVMetadataObject.ObjectType` (live) | Vision `VNBarcodeSymbology` (image) | Notes |
| --- | --- | --- | --- |
| `qr` | `.qr` | `.qr` | |
| `aztec` | `.aztec` | `.aztec` | |
| `pdf417` | `.pdf417` | `.pdf417` | |
| `data_matrix` | `.dataMatrix` | `.dataMatrix` | |
| `code128` | `.code128` | `.code128` | |
| `code39` | `.code39` | `.code39` | |
| `code93` | `.code93` | `.code93` | |
| `codabar` | `.codabar` (`#available(iOS 15.0, *)`) | `.codabar` (`#available(iOS 15.0, *)`) | Skip on iOS 13/14 |
| `ean13` | `.ean13` | `.ean13` | |
| `upca` | `.ean13` | `.ean13` | UPC-A is an EAN-13 subset; report as `ean13` |
| `ean8` | `.ean8` | `.ean8` | |
| `upce` | `.upce` | `.upce` | |
| `itf` | `.interleaved2of5` plus `.itf14` on iOS 15+ | `.i2of5` plus `.itf14` | Report canonical `itf` |
| `all` | Expands to the 13 tokens above | Expands to the 13 tokens above | Excludes `gs1_databar` |
| `gs1_databar` | `.gs1DataBar` (`#available(iOS 15.0, *)`) | `.gs1DataBar` (`#available(iOS 15.0, *)`) | iOS-only extra, not part of `all` |

Output mapping back to canonical tokens:

- `.qr` → `qr`, `.aztec` → `aztec`, `.pdf417` → `pdf417`, `.dataMatrix` →
  `data_matrix`, `.code128` → `code128`, `.code39` → `code39`, `.code93` →
  `code93`, `.codabar` → `codabar`, `.ean13` → `ean13`, `.ean8` → `ean8`,
  `.upce` → `upce`, `.interleaved2of5` / `.itf14` → `itf`, `.gs1DataBar` →
  `gs1_databar`.
- Filter output to the requested formats; a request for `upca` accepts
  `ean13` output. Unknown/unsupported observations are skipped.
- If `availableMetadataObjectTypes` excludes a requested type, intersect with it;
  fail with `ScanFailed(ERROR)` if no requested type is supported.

## 6. Permission and live scanner behaviour

- Request camera access with `AVCaptureDevice.authorizationStatus(for: .video)`
  + `AVCaptureDevice.requestAccess(for: .video)`. On `.notDetermined`, wait for
  the callback and hop to the main queue before presenting or failing.
- `.denied`/`.restricted`, or the user denying the prompt →
  `ScanFailed(CAMERA_PERMISSION_DENIED)` and release the busy gate.
- No capture device (`AVCaptureDevice.default(for: .video) == nil`, which is
  always the case on the **iOS simulator**) → `ScanFailed(CAMERA_UNAVAILABLE)`.
  The simulator cannot test live scanning; `scanImage` and `recognizeText`
  work with image files there.
- Live scanner uses `AVCaptureSession` + `AVCaptureDeviceInput` +
  `AVCaptureMetadataOutput` + `AVCaptureVideoPreviewLayer`, a Cancel control,
  a torch toggle when `device.hasTorch`, the optional prompt, and a framing
  overlay if desired. Start the session on a dedicated queue.
- `continuous=false`: emit `CodeScanned` for every code in the frame, then
  finish and emit `ScanCancelled`. `continuous=true`: keep scanning, dedupe
  repeats (the draft used a 1.5 s `format|data` window).
- **Single-session / BUSY semantics**: one Vision operation (live scan,
  `ScanImage` or `RecognizeText`) may be active at a time, using a shared lock
  and releasing it on completion/failure/cancel. A concurrent `Scan` or
  `ScanImage` request emits `ScanFailed(BUSY)`; a concurrent `RecognizeText`
  emits `RecognitionFailed(BUSY)`. Do not let a late teardown of an old
  operation release a newer operation's gate.

## 7. Image scanning and OCR implementation notes

- `ScanImage`: load with `UIImage(contentsOfFile:)`/`CGImage` and orientation
  mapping; run `VNDetectBarcodesRequest` via `VNImageRequestHandler`. Set
  `request.symbologies` from the requested tokens when non-empty. Map every
  `VNBarcodeObservation.payloadStringValue` plus `observation.symbology` to
  canonical `{data, format}`, filter by allowed output formats, and dispatch
  `CodesDetected` even when `codes` is empty. Decode/perform failures map to
  `UNREADABLE_IMAGE` or `ERROR` as described above.
- `RecognizeText`: run `VNRecognizeTextRequest`:
  - `request.recognitionLevel = .accurate`
  - `request.usesLanguageCorrection = languageCorrection`
  - `request.recognitionLanguages = languages` when non-empty
  - take `topCandidates(1).first` per `VNRecognizedTextObservation`, skip empty
    strings, convert `boundingBox` to top-left pixel coordinates as above,
    join lines with `"\n"`, and emit `TextRecognized` with all lines and image
    `width`/`height`.
- Run image work on a background queue, then dispatch events on the main queue;
  release the busy gate in `defer`/`finally`.

## 8. Verification checklist (macOS + Xcode)

1. **Manifest and Swift sources**: add back `platforms: ["android","ios"]` and
   the four `ios` bridge entries from section 1; put the Swift files under
   `resources/ios/`; run `php artisan native:plugin:validate` in a host app and
   confirm it passes (no missing iOS implementation warnings).
2. **Compile in a host app**: install/register the plugin and run
   `php artisan native:run ios` (or build with Xcode). Confirm the plugin Swift
   files compile into the `NativePHP` target and the generated
   `PluginBridgeFunctionRegistration.swift` registers `Vision.Scan`,
   `Vision.ScanImage`, `Vision.RecognizeText` and `Vision.Cancel`.
3. **Info.plist permission**: confirm the built app's Info.plist contains
   `NSCameraUsageDescription` from `ios.info_plist`, and that the permission
   prompt appears on first live scan. Test both Allow and Deny:
   denial must emit `ScanFailed(CAMERA_PERMISSION_DENIED)`.
4. **Live scan on a real device** (the simulator has no camera; there
   `Vision.Scan` must emit `ScanFailed(CAMERA_UNAVAILABLE)`):
   scan real QR / EAN-13 / Code 128 codes; verify `CodeScanned` payload
   `{id, data, format}`, `continuous=false` finishing with `ScanCancelled`,
   `continuous=true` continuing, torch toggle, prompt text, Cancel/back emitting
   `ScanCancelled`, and a second `Vision.Scan` while active emitting
   `ScanFailed(BUSY)`.
5. **`scanImage` with a QR fixture**: bundle a known QR image; verify
   `CodesDetected` with the expected `data` and `format` (`qr`), an image with
   no codes returning `codes: []`, a missing path returning
   `ScanFailed(FILE_NOT_FOUND)`, and a corrupt file returning
   `ScanFailed(UNREADABLE_IMAGE)`.
6. **OCR with a text fixture**: run `Vision::recognizeText` on a receipt-like
   image; verify `TextRecognized` has the expected `text`, non-empty `lines`
   with pixel `box {x,y,width,height}` inside `width`/`height`, and that
   `languageCorrection` and `languages: ["es","en"]` are applied. Check a
   corrupt/missing file returns `RecognitionFailed` with the right reason.
7. **Events reach PHP**: in the host app verify both WebView and Edge/PHP modes
   receive events via `#[On(CodeScanned::class)]` etc., with correlation ids
   echoed and the payload keys matching section 4.
8. **Flip the status**: once all of the above is verified, update
   `nativephp.json`, `README.md` (Android/iOS status table and remove the
   "Android today" lead if appropriate), `docs/limitations.md`,
   `docs/platform-formats.md`, `docs/api.md` and `CHANGELOG.md` to declare iOS
   implemented and verified, and update `tests/PluginTest.php` accordingly.

## 9. Status of the removed draft

Commit `2c4db5a` (`feat(native): Android ML Kit + CameraX scanner/OCR and iOS
AVFoundation + Vision scanner/OCR`) contains the earlier draft Swift files:
`VisionFunctions.swift`, `VisionFormats.swift`, `VisionEvents.swift`,
`VisionScannerManager.swift`, `VisionScannerViewController.swift` and
`VisionImageAnalyzer.swift`. They were written without access to Xcode, never
compiled or run, and are not part of the published package. Use them as a
starting point only after reviewing them against this contract and verifying
them on the checklist above.
