# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project adheres
to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `docs/ios-implementation.md` — complete handoff contract for a future iOS
  implementer with macOS/Xcode: manifest fields to restore, bridge function
  parameters, event FQCNs and payloads, AVFoundation/Vision format mapping,
  permission flow, busy semantics, event dispatch mechanism and verification
  checklist.
- `resources/ios/README.md` — points to the handoff document and explains where
  future Swift sources belong.
- `CHANGELOG.md`.

### Changed

- `nativephp.json` declares `"platforms": ["android"]` and no longer advertises
  iOS bridge functions with no Swift implementation. `ios.min_version` and
  `ios.info_plist.NSCameraUsageDescription` remain as contract metadata, and the
  Android dependencies, permissions and `post_compile` hook are unchanged.
- README, docs and tests describe Android as the only shipped platform and point
  to the pending iOS contract. The PHP API and the six event payloads are
  platform-neutral and unchanged.

### Removed

- Unverified draft Swift sources under `resources/ios/` (from commit `2c4db5a`).
  They were never compiled or verified on macOS/Xcode and are no longer part of
  the published package; git history keeps them for reference. No untested
  Swift code is published.
