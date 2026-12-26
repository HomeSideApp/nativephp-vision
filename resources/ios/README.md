# iOS sources (not shipped yet)

This package is Android-only today: `nativephp.json` declares
`"platforms": ["android"]`, and no Swift sources ship here, so an iOS build does
not compile this plugin.

When implementing iOS on macOS/Xcode, place Swift files directly in this
directory (for example `VisionFunctions.swift` and helper files). NativePHP's
`IOSPluginCompiler` copies the `.swift` files found here into the host app's
synchronized `NativePHP` folder (see `SwiftSourceFilter` for the exclusions:
`Package.swift`, `Tests/` and dot-directories are skipped).

The complete handoff contract — manifest fields to restore, bridge functions,
event payloads, AVFoundation/Vision format mapping, permission flow, dispatch
mechanism and verification checklist — is in
[`docs/ios-implementation.md`](../../docs/ios-implementation.md).

Draft Swift from commit `2c4db5a` is kept in git history for reference only; it
was never compiled or verified and was removed from the published package.
