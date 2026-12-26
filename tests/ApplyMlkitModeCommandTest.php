<?php

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

uses(TestCase::class);

const VISION_BUNDLED_BARCODE = 'com.google.mlkit:barcode-scanning:17.3.0';
const VISION_BUNDLED_TEXT = 'com.google.mlkit:text-recognition:16.0.1';
const VISION_UNBUNDLED_BARCODE = 'com.google.android.gms:play-services-mlkit-barcode-scanning:18.3.1';
const VISION_UNBUNDLED_TEXT = 'com.google.android.gms:play-services-mlkit-text-recognition:19.0.1';

function visionHookBuildFixture(): string
{
    $base = sys_get_temp_dir().'/vision-mlkit-'.bin2hex(random_bytes(8));
    mkdir($base.'/app/src/main', 0777, true);

    file_put_contents($base.'/app/build.gradle.kts', <<<'GRADLE'
plugins {
    id("com.android.application")
}

android {
    namespace = "com.test.app"
}

dependencies {
    // BEGIN nativephp-plugin-dependencies
    // Auto-generated on every build from installed plugins — do not edit.
    implementation("androidx.camera:camera-core:1.4.1")
    implementation("com.google.guava:guava:33.4.0-android")
    // END nativephp-plugin-dependencies
    implementation(libs.androidx.core.ktx)
}
GRADLE."\n");

    file_put_contents($base.'/app/src/main/AndroidManifest.xml', <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<manifest xmlns:android="http://schemas.android.com/apk/res/android">
    <application
        android:label="Test"
        android:supportsRtl="true">
        <activity
            android:name=".MainActivity"
            android:exported="true" />
    </application>
</manifest>
XML."\n");

    return $base;
}

function visionRemoveBuildFixture(string $base): void
{
    if (! is_dir($base)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }

    rmdir($base);
}

function runVisionMlkitHook(string $buildPath, ?string $mode, string $platform = 'android'): int
{
    $previousEnv = $_ENV['VISION_MLKIT_MODE'] ?? null;
    $previousServer = $_SERVER['VISION_MLKIT_MODE'] ?? null;

    if ($mode === null) {
        unset($_ENV['VISION_MLKIT_MODE'], $_SERVER['VISION_MLKIT_MODE']);
        putenv('VISION_MLKIT_MODE');
    } else {
        $_ENV['VISION_MLKIT_MODE'] = $mode;
        $_SERVER['VISION_MLKIT_MODE'] = $mode;
        putenv('VISION_MLKIT_MODE='.$mode);
    }

    try {
        return Artisan::call('nativephp:vision:apply-mlkit-mode', [
            '--platform' => $platform,
            '--build-path' => $buildPath,
            '--plugin-path' => dirname(__DIR__),
            '--app-id' => 'com.test.app',
            '--config' => '{}',
            '--plugins' => '[]',
        ]);
    } finally {
        if ($previousEnv === null) {
            unset($_ENV['VISION_MLKIT_MODE']);
        } else {
            $_ENV['VISION_MLKIT_MODE'] = $previousEnv;
        }

        if ($previousServer === null) {
            unset($_SERVER['VISION_MLKIT_MODE']);
        } else {
            $_SERVER['VISION_MLKIT_MODE'] = $previousServer;
        }

        $previousEnv === null
            ? putenv('VISION_MLKIT_MODE')
            : putenv('VISION_MLKIT_MODE='.$previousEnv);
    }
}

beforeEach(function () {
    $this->buildPath = visionHookBuildFixture();
    $this->gradlePath = $this->buildPath.'/app/build.gradle.kts';
    $this->manifestPath = $this->buildPath.'/app/src/main/AndroidManifest.xml';
});

afterEach(function () {
    visionRemoveBuildFixture($this->buildPath);
});

describe('ApplyMlkitModeCommand', function () {
    it('defaults to bundled ML Kit artifacts when VISION_MLKIT_MODE is unset', function () {
        expect(runVisionMlkitHook($this->buildPath, null))->toBe(0);

        $gradle = file_get_contents($this->gradlePath);
        $manifest = file_get_contents($this->manifestPath);

        expect($gradle)->toContain('// BEGIN homeside-vision-mlkit');
        expect($gradle)->toContain('// END homeside-vision-mlkit');
        expect($gradle)->toContain(VISION_BUNDLED_BARCODE);
        expect($gradle)->toContain(VISION_BUNDLED_TEXT);
        expect($gradle)->not->toContain(VISION_UNBUNDLED_BARCODE);
        expect($gradle)->not->toContain(VISION_UNBUNDLED_TEXT);
        expect($manifest)->not->toContain('com.google.mlkit.vision.DEPENDENCIES');
        expect($manifest)->not->toContain('homeside-vision-mlkit');
    });

    it('injects unbundled Play Services artifacts and the ML Kit dependencies meta-data in unbundled mode', function () {
        expect(runVisionMlkitHook($this->buildPath, 'unbundled'))->toBe(0);

        $gradle = file_get_contents($this->gradlePath);
        $manifest = file_get_contents($this->manifestPath);

        expect($gradle)->toContain('// BEGIN homeside-vision-mlkit');
        expect($gradle)->toContain(VISION_UNBUNDLED_BARCODE);
        expect($gradle)->toContain(VISION_UNBUNDLED_TEXT);
        expect($gradle)->not->toContain(VISION_BUNDLED_BARCODE);
        expect($gradle)->not->toContain(VISION_BUNDLED_TEXT);

        expect($manifest)->toContain('<!-- BEGIN homeside-vision-mlkit -->');
        expect($manifest)->toContain('<!-- END homeside-vision-mlkit -->');
        expect($manifest)->toContain('android:name="com.google.mlkit.vision.DEPENDENCIES"');
        expect($manifest)->toContain('android:value="barcode,ocr"');
        expect(strpos($manifest, 'com.google.mlkit.vision.DEPENDENCIES'))
            ->toBeLessThan(strpos($manifest, '</application>'));
    });

    it('is idempotent when run repeatedly in the same mode', function () {
        expect(runVisionMlkitHook($this->buildPath, 'unbundled'))->toBe(0);
        $gradleFirst = file_get_contents($this->gradlePath);
        $manifestFirst = file_get_contents($this->manifestPath);

        expect(runVisionMlkitHook($this->buildPath, 'unbundled'))->toBe(0);

        expect(file_get_contents($this->gradlePath))->toBe($gradleFirst);
        expect(file_get_contents($this->manifestPath))->toBe($manifestFirst);
        expect(substr_count($gradleFirst, '// BEGIN homeside-vision-mlkit'))->toBe(1);
        expect(substr_count($manifestFirst, '<!-- BEGIN homeside-vision-mlkit -->'))->toBe(1);
    });

    it('removes stale unbundled artifacts and meta-data when switching back to bundled', function () {
        expect(runVisionMlkitHook($this->buildPath, 'unbundled'))->toBe(0);

        expect(runVisionMlkitHook($this->buildPath, 'bundled'))->toBe(0);

        $gradle = file_get_contents($this->gradlePath);
        $manifest = file_get_contents($this->manifestPath);

        expect($gradle)->toContain(VISION_BUNDLED_BARCODE);
        expect($gradle)->toContain(VISION_BUNDLED_TEXT);
        expect($gradle)->not->toContain(VISION_UNBUNDLED_BARCODE);
        expect($gradle)->not->toContain(VISION_UNBUNDLED_TEXT);
        expect(substr_count($gradle, '// BEGIN homeside-vision-mlkit'))->toBe(1);

        expect($manifest)->not->toContain('com.google.mlkit.vision.DEPENDENCIES');
        expect($manifest)->not->toContain('homeside-vision-mlkit');
        expect($manifest)->toContain('</application>');
    });

    it('fails the build on an invalid mode without modifying the build files', function () {
        $gradleBefore = file_get_contents($this->gradlePath);
        $manifestBefore = file_get_contents($this->manifestPath);

        expect(runVisionMlkitHook($this->buildPath, 'gms'))->toBe(1);

        $output = Artisan::output();
        expect($output)->toContain('VISION_MLKIT_MODE');
        expect($output)->toContain('gms');
        expect($output)->toContain('bundled');
        expect($output)->toContain('unbundled');

        expect(file_get_contents($this->gradlePath))->toBe($gradleBefore);
        expect(file_get_contents($this->manifestPath))->toBe($manifestBefore);
    });

    it('does nothing for iOS builds even with an invalid mode', function () {
        $gradleBefore = file_get_contents($this->gradlePath);
        $manifestBefore = file_get_contents($this->manifestPath);

        expect(runVisionMlkitHook($this->buildPath, 'gms', 'ios'))->toBe(0);

        expect(file_get_contents($this->gradlePath))->toBe($gradleBefore);
        expect(file_get_contents($this->manifestPath))->toBe($manifestBefore);
    });
});
