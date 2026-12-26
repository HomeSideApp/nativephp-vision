<?php

namespace HomeSide\Vision;

use HomeSide\Vision\Exceptions\VisionException;
use Illuminate\Support\Str;

/**
 * PHP entry point for the native vision bridge.
 *
 * Every call is fire-and-forget: results come back asynchronously as native
 * events ({@see Events\CodeScanned}, {@see Events\CodesDetected},
 * {@see Events\ScanCancelled}, {@see Events\ScanFailed},
 * {@see Events\TextRecognized}, {@see Events\RecognitionFailed}).
 */
class VisionBridge
{
    /**
     * Canonical cross-platform barcode formats.
     *
     * @var list<string>
     */
    public const FORMATS = [
        'qr',
        'aztec',
        'pdf417',
        'data_matrix',
        'code128',
        'code39',
        'code93',
        'codabar',
        'ean13',
        'ean8',
        'upca',
        'upce',
        'itf',
    ];

    /**
     * Documented iOS-only extra formats. Not expanded by "all".
     *
     * @var list<string>
     */
    public const IOS_ONLY_FORMATS = [
        'gs1_databar',
    ];

    /** Expand to every canonical cross-platform format. */
    public const ALL_FORMAT = 'all';

    public const MLKIT_MODE_BUNDLED = 'bundled';

    public const MLKIT_MODE_UNBUNDLED = 'unbundled';

    /**
     * Every accepted format token.
     *
     * @var list<string>
     */
    public const ALLOWED_FORMATS = [
        ...self::FORMATS,
        self::ALL_FORMAT,
        ...self::IOS_ONLY_FORMATS,
    ];

    /**
     * Start a fluent live scanner request.
     */
    public function scan(): PendingScan
    {
        return new PendingScan($this);
    }

    /**
     * ML Kit model mode compiled into the Android app.
     *
     * Reads the same VISION_MLKIT_MODE environment variable the build-time
     * hook consumes: "bundled" (default, offline models in the APK) or
     * "unbundled" (Google Play services on-demand models).
     */
    public function mlkitMode(): string
    {
        $mode = env('VISION_MLKIT_MODE', self::MLKIT_MODE_BUNDLED);

        return is_string($mode) && strtolower(trim($mode)) === self::MLKIT_MODE_UNBUNDLED
            ? self::MLKIT_MODE_UNBUNDLED
            : self::MLKIT_MODE_BUNDLED;
    }

    /**
     * Cancel the active live scan session (or a specific correlation id).
     */
    public function cancel(?string $id = null): void
    {
        $payload = $id === null ? [] : ['id' => $id];

        $this->dispatch('Vision.Cancel', $payload);
    }

    /**
     * Scan barcodes/QR codes from an existing local image file.
     *
     * @param  list<string>  $formats
     */
    public function scanImage(string $path, array $formats = ['all'], ?string $id = null): void
    {
        $this->assertReadablePath($path);
        $formats = $this->validateFormats($formats);

        $this->dispatch('Vision.ScanImage', [
            'id' => $id ?? $this->generateId(),
            'path' => $path,
            'formats' => $formats,
        ]);
    }

    /**
     * Run offline OCR on an existing local image file.
     *
     * @param  list<string>  $languages
     */
    public function recognizeText(
        string $path,
        array $languages = ['es', 'en'],
        bool $languageCorrection = false,
        ?string $id = null,
    ): void {
        $this->assertReadablePath($path);
        $languages = $this->validateLanguages($languages);

        $this->dispatch('Vision.RecognizeText', [
            'id' => $id ?? $this->generateId(),
            'path' => $path,
            'languages' => $languages,
            'languageCorrection' => $languageCorrection,
        ]);
    }

    /**
     * Validate and return the format list, rejecting unknown tokens early.
     *
     * @param  array<int, mixed>  $formats
     * @return list<string>
     */
    public function validateFormats(array $formats): array
    {
        if ($formats === []) {
            throw VisionException::invalidArguments('At least one barcode format is required.');
        }

        $validated = [];

        foreach ($formats as $format) {
            if (! is_string($format)) {
                throw VisionException::invalidArguments('Barcode formats must be strings.');
            }

            if (! in_array($format, self::ALLOWED_FORMATS, true)) {
                throw VisionException::invalidArguments(
                    "Unsupported barcode format \"{$format}\". Supported: ".implode(', ', self::ALLOWED_FORMATS).'.'
                );
            }

            $validated[] = $format;
        }

        return array_values($validated);
    }

    /**
     * Validate and return the OCR language list.
     *
     * @param  array<int, mixed>  $languages
     * @return list<string>
     */
    public function validateLanguages(array $languages): array
    {
        if ($languages === []) {
            throw VisionException::invalidArguments('At least one OCR language is required.');
        }

        $validated = [];

        foreach ($languages as $language) {
            if (! is_string($language) || trim($language) === '') {
                throw VisionException::invalidArguments('OCR languages must be non-empty strings.');
            }

            $validated[] = $language;
        }

        return array_values($validated);
    }

    /**
     * Ensure the path is a non-empty existing local file.
     */
    public function assertReadablePath(string $path): void
    {
        if (trim($path) === '') {
            throw VisionException::invalidArguments('File path must not be empty.');
        }

        if (! is_file($path)) {
            throw VisionException::fileNotFound($path);
        }
    }

    /**
     * Generate a correlation id for a bridge request.
     */
    public function generateId(): string
    {
        return (string) Str::uuid();
    }

    /**
     * Send a bridge call if the native runtime is available.
     *
     * In dev/CLI contexts nativephp_call() may not exist; in that case the
     * call is a silent no-op, matching the other NativePHP plugins. Returns
     * true only when the bridge replies with a success status.
     *
     * @param  array<string, mixed>  $payload
     */
    public function dispatch(string $method, array $payload): bool
    {
        if (! function_exists('nativephp_call')) {
            return false;
        }

        $result = nativephp_call($method, json_encode((object) $payload));

        if ($result) {
            $decoded = json_decode($result, true);

            return is_array($decoded)
                && isset($decoded['status'])
                && $decoded['status'] === 'success';
        }

        return false;
    }
}
