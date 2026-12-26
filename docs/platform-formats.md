# Platform Format Matrix

Canonical format tokens accepted by `Vision::scan()` and `Vision::scanImage()`.
Android is implemented today; the iOS column documents the pending iOS contract
defined in [ios-implementation.md](ios-implementation.md) (the manifest is
currently Android-only and no Swift ships).

| Token | Android (ML Kit Barcode) | iOS (planned: AVFoundation metadata / Vision) | Notes |
| --- | --- | --- | --- |
| `qr` | `FORMAT_QR_CODE` | `qr` | Both |
| `aztec` | `FORMAT_AZTEC` | `aztec` | Both |
| `pdf417` | `FORMAT_PDF_417` | `pdf417` | Both |
| `data_matrix` | `FORMAT_DATA_MATRIX` | `dataMatrix` | Both |
| `code128` | `FORMAT_CODE_128` | `code128` | Both |
| `code39` | `FORMAT_CODE_39` | `code39` | Both |
| `code93` | `FORMAT_CODE_93` | `code93` | Both |
| `codabar` | `FORMAT_CODABAR` | `codabar` (iOS 15+) | Both |
| `ean13` | `FORMAT_EAN_13` | `ean13` | Planned iOS reports UPC-A as ean13 |
| `ean8` | `FORMAT_EAN_8` | `ean8` | Both |
| `upca` | `FORMAT_UPC_A` | `ean13` (UPC-A is a subset) | Android returns `upca`; planned iOS reports `ean13` |
| `upce` | `FORMAT_UPC_E` | `upce` | Both |
| `itf` | `FORMAT_ITF` | `interleaved2of5` (+ `itf14` on iOS 15+) | Both (ITF-14 on iOS) |
| `all` | Expands to the 13 tokens above | Expands to the 13 tokens above | Excludes `gs1_databar` |
| `gs1_databar` | Ignored | `gs1DataBar` (iOS 15+) | Planned iOS-only extra, not part of `all` |

## Notes

- **Android** maps canonical tokens to ML Kit `Barcode` format constants.
  `all` includes every supported Android format listed above; `gs1_databar`
  is ignored on Android.
- **iOS (pending)** will map AVFoundation `AVMetadataObject.ObjectType` and
  `VNDetectBarcodesRequest` symbologies. `ean13` and `upca` share the EAN-13
  family, so UPC-A codes may be reported with the `ean13` format. See
  [ios-implementation.md](ios-implementation.md) for the complete mapping and
  handoff checklist.
- `Vision::cancel()` and live scanning are camera-session operations and do
  not use formats.
- OCR is independent of barcode formats; see [limitations.md](limitations.md)
  for language support.
