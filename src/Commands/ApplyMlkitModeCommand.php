<?php

namespace HomeSide\Vision\Commands;

use Native\Mobile\Plugins\Commands\NativePluginHookCommand;

/**
 * Android post_compile hook that selects bundled vs Google Play Services
 * (unbundled) ML Kit dependencies and manifest metadata from VISION_MLKIT_MODE.
 *
 * Runs after NativePHP's Android plugin compiler has merged the manifest and
 * appended its own dependency block, and before Gradle compiles the app.
 */
class ApplyMlkitModeCommand extends NativePluginHookCommand
{
    public const MODE_BUNDLED = 'bundled';

    public const MODE_UNBUNDLED = 'unbundled';

    /** @var list<string> */
    public const BUNDLED_ARTIFACTS = [
        'com.google.mlkit:barcode-scanning:17.3.0',
        'com.google.mlkit:text-recognition:16.0.1',
    ];

    /** @var list<string> */
    public const UNBUNDLED_ARTIFACTS = [
        'com.google.android.gms:play-services-mlkit-barcode-scanning:18.3.1',
        'com.google.android.gms:play-services-mlkit-text-recognition:19.0.1',
    ];

    protected $signature = 'nativephp:vision:apply-mlkit-mode';

    protected $description = 'Apply the VISION_MLKIT_MODE ML Kit dependency and manifest configuration';

    public function handle(): int
    {
        if (! $this->isAndroid()) {
            return self::SUCCESS;
        }

        $rawMode = env('VISION_MLKIT_MODE');
        $mode = is_string($rawMode) ? strtolower(trim($rawMode)) : '';

        if ($mode === '') {
            $mode = self::MODE_BUNDLED;
        }

        if (! in_array($mode, [self::MODE_BUNDLED, self::MODE_UNBUNDLED], true)) {
            $this->error(
                'Invalid VISION_MLKIT_MODE value "'.$rawMode.'". Supported values: bundled|unbundled.'
            );

            return self::FAILURE;
        }

        $gradlePath = $this->buildPath().'/app/build.gradle.kts';
        $manifestPath = $this->buildPath().'/app/src/main/AndroidManifest.xml';

        if (! is_file($gradlePath)) {
            $this->error("Cannot apply VISION_MLKIT_MODE: build file not found at {$gradlePath}");

            return self::FAILURE;
        }

        if (! is_file($manifestPath)) {
            $this->error("Cannot apply VISION_MLKIT_MODE: Android manifest not found at {$manifestPath}");

            return self::FAILURE;
        }

        $artifacts = $mode === self::MODE_UNBUNDLED
            ? self::UNBUNDLED_ARTIFACTS
            : self::BUNDLED_ARTIFACTS;

        $gradle = file_get_contents($gradlePath);
        $updatedGradle = $this->applyGradleMode($gradle, $artifacts, $mode);

        if ($updatedGradle === null) {
            $this->error('Cannot apply VISION_MLKIT_MODE: could not locate dependencies { } in app/build.gradle.kts');

            return self::FAILURE;
        }

        $manifest = file_get_contents($manifestPath);
        $updatedManifest = $this->applyManifestMode($manifest, $mode);

        if ($updatedManifest === null) {
            $this->error('Cannot apply VISION_MLKIT_MODE: could not locate </application> in AndroidManifest.xml');

            return self::FAILURE;
        }

        file_put_contents($gradlePath, $updatedGradle);
        file_put_contents($manifestPath, $updatedManifest);

        $provider = $mode === self::MODE_UNBUNDLED
            ? 'Google Play services on-demand models'
            : 'bundled offline models';

        $this->info("Applied VISION_MLKIT_MODE={$mode} ({$provider})");

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $artifacts
     */
    protected function applyGradleMode(string $gradle, array $artifacts, string $mode): ?string
    {
        $begin = '// BEGIN homeside-vision-mlkit';
        $end = '// END homeside-vision-mlkit';

        $lines = [
            "    {$begin}",
            "    // Managed by homeside/nativephp-vision (VISION_MLKIT_MODE={$mode})",
        ];

        foreach ($artifacts as $artifact) {
            $lines[] = "    implementation(\"{$artifact}\")";
        }

        $lines[] = "    {$end}";

        $block = implode("\n", $lines)."\n";

        if (str_contains($gradle, $begin) && str_contains($gradle, $end)) {
            return preg_replace(
                '/[ \t]*'.preg_quote($begin, '/').'.*?'.preg_quote($end, '/').'[ \t]*\r?\n?/s',
                $block,
                $gradle,
                1
            );
        }

        $coreEnd = '// END nativephp-plugin-dependencies';

        if (($pos = strpos($gradle, $coreEnd)) !== false) {
            $lineEnd = strpos($gradle, "\n", $pos);

            if ($lineEnd === false) {
                return rtrim($gradle)."\n".$block;
            }

            return substr($gradle, 0, $lineEnd + 1).$block.substr($gradle, $lineEnd + 1);
        }

        $closingBrace = $this->findDependenciesClosingBrace($gradle);

        if ($closingBrace === null) {
            return null;
        }

        $before = rtrim(substr($gradle, 0, $closingBrace));

        return $before."\n".$block.substr($gradle, $closingBrace);
    }

    protected function applyManifestMode(string $manifest, string $mode): ?string
    {
        $begin = '<!-- BEGIN homeside-vision-mlkit -->';
        $end = '<!-- END homeside-vision-mlkit -->';

        $existingBlock = '/[ \t]*'.preg_quote($begin, '/').'.*?'.preg_quote($end, '/').'[ \t]*\r?\n?/s';

        if (preg_match($existingBlock, $manifest) === 1) {
            $manifest = preg_replace($existingBlock, '', $manifest, 1);
        }

        if ($mode !== self::MODE_UNBUNDLED) {
            return $manifest;
        }

        $closingPos = strrpos($manifest, '</application>');

        if ($closingPos === false) {
            return null;
        }

        $block = "        {$begin}\n"
            ."        <meta-data\n"
            ."            android:name=\"com.google.mlkit.vision.DEPENDENCIES\"\n"
            ."            android:value=\"barcode,ocr\" />\n"
            ."        {$end}\n";

        $lineStart = strrpos(substr($manifest, 0, $closingPos), "\n");
        $lineStart = $lineStart === false ? 0 : $lineStart + 1;
        $indent = substr($manifest, $lineStart, $closingPos - $lineStart);

        if (trim($indent) !== '') {
            return substr($manifest, 0, $closingPos)."\n".$block.substr($manifest, $closingPos);
        }

        return substr($manifest, 0, $lineStart).$block.substr($manifest, $lineStart);
    }

    protected function findDependenciesClosingBrace(string $gradle): ?int
    {
        if (! preg_match('/\bdependencies\s*\{/', $gradle, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $start = $match[0][1] + strlen($match[0][0]) - 1;
        $length = strlen($gradle);
        $depth = 0;
        $inString = false;
        $quote = '';

        for ($i = $start; $i < $length; $i++) {
            $char = $gradle[$i];

            if ($inString) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"' || $char === "'") {
                $inString = true;
                $quote = $char;

                continue;
            }

            if ($char === '/' && $i + 1 < $length && $gradle[$i + 1] === '/') {
                $newline = strpos($gradle, "\n", $i);

                if ($newline === false) {
                    return null;
                }

                $i = $newline;

                continue;
            }

            if ($char === '/' && $i + 1 < $length && $gradle[$i + 1] === '*') {
                $close = strpos($gradle, '*/', $i + 2);

                if ($close === false) {
                    return null;
                }

                $i = $close + 1;

                continue;
            }

            if ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;

                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }
}
