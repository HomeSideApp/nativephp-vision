# API Reference

All PHP entry points live on the `HomeSide\Vision\Vision` facade and call
`nativephp_call('Vision.*', json)`. Requests are fire-and-forget: results are
delivered only through native events.

## Live scanner

```php
Vision::scan()
    ->formats(['qr', 'ean13'])
    ->continuous(true)
    ->torch(true)
    ->prompt('Scan a barcode')
    ->id('scan-1')
    ->start();
```

`Vision::scan()` returns a `PendingScan` builder. Calling `start()` dispatches
`Vision.Scan`; if `start()` is never called it auto-starts on destruction.
Calling `start()` more than once dispatches only once.

| Builder method | Default | Bridge payload |
| --- | --- | --- |
| `formats(array $formats)` | `['all']` | `formats` |
| `continuous(bool $continuous = true)` | `false` | `continuous` |
| `torch(bool $torch = true)` | `false` | `torch` |
| `prompt(?string $prompt)` | `null` (omitted) | `prompt` when non-null |
| `id(?string $id)` | generated UUID | `id` |

Payload shape:

```json
{"id":"scan-1","formats":["qr","ean13"],"continuous":true,"torch":true,"prompt":"Scan a barcode"}
```

### Cancel

```php
Vision::cancel();          // cancels the active session
Vision::cancel('scan-1');  // cancels a specific correlation id
```

Dispatches `Vision.Cancel` with `{}` or `{"id":"scan-1"}`.

## Scan an image file

```php
Vision::scanImage(string $path, array $formats = ['all'], ?string $id = null): void
```

Dispatches `Vision.ScanImage`:

```json
{"id":"image-1","path":"/path/photo.jpg","formats":["all"]}
```

`$path` must be an existing local file. Missing files throw
`VisionException` with code `FILE_NOT_FOUND`; empty paths and invalid formats
throw `INVALID_ARGUMENTS`. Detection results arrive as `CodesDetected`
(empty `codes` list when nothing is found); failures arrive as `ScanFailed`
(`FILE_NOT_FOUND`, `UNREADABLE_IMAGE`, `BUSY`, `ERROR`).

## Recognize text (OCR)

```php
Vision::recognizeText(
    string $path,
    array $languages = ['es', 'en'],
    bool $languageCorrection = false,
    ?string $id = null,
): void
```

Dispatches `Vision.RecognizeText`:

```json
{"id":"ocr-1","path":"/path/receipt.jpg","languages":["es","en"],"languageCorrection":false}
```

`$path` must be an existing local file. `$languages` must be a non-empty list of
non-empty strings. Results arrive as `TextRecognized`; failures arrive as
`RecognitionFailed` (`FILE_NOT_FOUND`, `UNREADABLE_IMAGE`, `BUSY`, `ERROR`).

## Android ML Kit mode

```php
Vision::mlkitMode(): string
```

Returns the `VISION_MLKIT_MODE` value bundled with the app: `bundled`
(default, offline models embedded in the APK) or `unbundled` (Google Play
services on-demand models). It performs no native bridge call. Unknown runtime
values fall back to `bundled`; the build hook rejects unknown values during the
Android build. See [android-models.md](android-models.md).

## Formats

Accepted strings:

`qr, aztec, pdf417, data_matrix, code128, code39, code93, codabar, ean13,
ean8, upca, upce, itf, all`

`gs1_databar` is accepted as the documented iOS-only extra for the future iOS
implementation (see [ios-implementation.md](ios-implementation.md)) and is
**not** included when `all` is expanded. Unknown formats, empty format lists
and non-string entries throw `VisionException` with code `INVALID_ARGUMENTS`.
See [platform-formats.md](platform-formats.md) for the planned per-platform
mappings.

## Exceptions

`HomeSide\Vision\Exceptions\VisionException` exposes:

- `VisionException::INVALID_ARGUMENTS` — malformed formats/languages/path.
- `VisionException::FILE_NOT_FOUND` — `scanImage`/`recognizeText` path does
  not exist as a local file.

The code is available on `$exception->errorCode`.

## Events

Every event implements `Native\Mobile\Events\Contracts\DispatchableFromNative`
so it works in WebView and Edge modes. Listen with
`#[On(HomeSide\Vision\Events\CodeScanned::class)]` or Laravel listeners.

### `CodeScanned`

```php
new CodeScanned(data: 'https://example.com', format: 'qr', id: 'scan-1');
```

Payload: `{id, data, format}`. Emitted once per recognized code during a live
scan (all codes in the frame when multiple are present).

### `CodesDetected`

```php
new CodesDetected(path: '/path/photo.jpg', codes: [
    ['data' => 'ABC-123', 'format' => 'code128'],
], id: 'image-1');
```

Payload: `{id, path, codes: [{data, format}]}`. For `scanImage`.

### `ScanCancelled`

Payload: `{id}`. User closed the scanner or the scan was cancelled.

### `ScanFailed`

Payload: `{id, reason}`. Reasons: `CAMERA_PERMISSION_DENIED`,
`CAMERA_UNAVAILABLE`, `BUSY`, `FILE_NOT_FOUND`, `UNREADABLE_IMAGE`,
`ERROR`. (`CAMERA_PERMISSION_DENIED` and `CAMERA_UNAVAILABLE` apply to live
scanning; the future iOS contract on the simulator also uses
`CAMERA_UNAVAILABLE`, see [ios-implementation.md](ios-implementation.md).)

### `TextRecognized`

Payload: `{id, path, text, lines: [{text, box: {x, y, width, height}}], width,
height}`. `lines` boxes and `width`/`height` are in image pixel coordinates.

### `RecognitionFailed`

Payload: `{id, reason}`. Reasons: `FILE_NOT_FOUND`, `UNREADABLE_IMAGE`,
`BUSY`, `ERROR`.

## Dev/CLI behavior

When `nativephp_call()` is unavailable (plain CLI/dev context) the PHP API
still validates arguments and throws on invalid input, but otherwise performs
a silent no-op, matching the other NativePHP plugins.
