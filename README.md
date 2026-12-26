# NativePHP Vision

Barcode/QR scanning and offline OCR for [NativePHP Mobile](https://nativephp.com/mobile), built on free native engines:

- **Android**: ML Kit Barcode Scanning + ML Kit Text Recognition (bundled Latin model) + CameraX.
- **iOS**: not implemented yet. No Swift code ships in this package; the planned contract uses AVFoundation metadata capture + Vision `VNRecognizeTextRequest` / `VNDetectBarcodesRequest`.

**Android today.** `nativephp.json` declares the plugin as Android-only, and the PHP API and event payloads are platform-neutral, so a future iOS implementation can add AVFoundation + Vision without changing the app-facing API. See [docs/ios-implementation.md](docs/ios-implementation.md) for the complete handoff contract and verification checklist.

No paid scanner plugin, no network call, no API key.

## Requirements

- PHP `^8.2`
- `nativephp/mobile` `^4.0`
- Android API 23+ (runtime `CAMERA` permission is declared by the plugin)
- iOS: not implemented yet (Android-only manifest, no Swift shipped). The planned minimum is iOS 13.0 using system frameworks only, no Swift packages or CocoaPods; see [docs/ios-implementation.md](docs/ios-implementation.md).

## Installation

```bash
composer require homeside/nativephp-vision

php artisan native:plugin:register homeside/nativephp-vision
```

## Quick start

```php
use HomeSide\Vision\Vision;
use HomeSide\Vision\Events\CodeScanned;
use HomeSide\Vision\Events\ScanCancelled;
use HomeSide\Vision\Events\ScanFailed;
use Native\Mobile\Attributes\On;

// Live camera scanner
Vision::scan()
    ->formats(['qr', 'ean13', 'code128'])
    ->continuous(false)
    ->torch(false)
    ->prompt('Scan the product barcode')
    ->id('scan-1')
    ->start();

#[On(CodeScanned::class)]
public function onCodeScanned(string $data, string $format, ?string $id = null): void
{
    // ...
}

// Cancel an active session
Vision::cancel('scan-1');

// Scan all barcodes present in an existing image file
Vision::scanImage('/path/to/photo.jpg', ['all'], 'image-1');

// Offline OCR
Vision::recognizeText('/path/to/receipt.jpg', ['es', 'en'], false, 'ocr-1');
```

Calls are fire-and-forget: results arrive as native events.

## Events

| Event | Payload |
| --- | --- |
| `CodeScanned` | `{id, data, format}` |
| `CodesDetected` | `{id, path, codes: [{data, format}]}` |
| `ScanCancelled` | `{id}` |
| `ScanFailed` | `{id, reason}` |
| `TextRecognized` | `{id, path, text, lines: [{text, box: {x, y, width, height}}], width, height}` |
| `RecognitionFailed` | `{id, reason}` |

## Android ML Kit model modes

Choose at build time how ML Kit models ship in the Android app via
`VISION_MLKIT_MODE` in the app `.env`:

```dotenv
# Default when unset: models embedded in the APK, fully offline (≈ +6.4 MB)
VISION_MLKIT_MODE=bundled

# Smaller APK (≈ +200 KB): models downloaded on demand via Google Play services
# VISION_MLKIT_MODE=unbundled
```

| Mode | Artifacts | Tradeoff |
| --- | --- | --- |
| `bundled` (default) | `com.google.mlkit:barcode-scanning:17.3.0`, `com.google.mlkit:text-recognition:16.0.1` | ≈ +6.4 MB APK, works fully offline |
| `unbundled` | `com.google.android.gms:play-services-mlkit-barcode-scanning:18.3.1`, `com.google.android.gms:play-services-mlkit-text-recognition:19.0.1` | ≈ +200 KB client, needs Google Play services and a download on first use; fails on devices without GMS or an offline first run |

Set the variable in the app `.env` and rebuild the Android app. The Kotlin
code is identical for both modes; a `post_compile` hook injects the chosen
dependencies into `app/build.gradle.kts` and, in `unbundled` mode, the
`com.google.mlkit.vision.DEPENDENCIES=barcode,ocr` manifest meta-data. Unknown
values fail the build with a message listing `bundled|unbundled`. At runtime,
`Vision::mlkitMode()` returns the configured mode (`bundled` or `unbundled`).
See [docs/android-models.md](docs/android-models.md) for details.

## Status of this repository

| | |
| --- | --- |
| Android | live scanner, image scan (`scanImage`) and OCR, verified on the Android emulator |
| iOS | not implemented; the manifest declares the plugin as Android-only and no Swift ships, so an iOS build does not compile this plugin. Contract and handoff: [docs/ios-implementation.md](docs/ios-implementation.md) |
| Tests | PHP Pest unit (manifest, bridge payloads, events, ML Kit hook) + Pint + CI on PHP 8.4 and 8.5 |
| License | MIT |

## Documentation

- [API reference](docs/api.md)
- [Android ML Kit model modes](docs/android-models.md)
- [Platform format matrix](docs/platform-formats.md)
- [iOS implementation handoff](docs/ios-implementation.md)
- [Limitations and known constraints](docs/limitations.md)

## License

MIT — see [LICENSE](LICENSE).
