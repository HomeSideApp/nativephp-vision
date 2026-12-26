<?php

use HomeSide\Vision\Exceptions\VisionException;
use HomeSide\Vision\Vision;
use HomeSide\Vision\VisionServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Facade;
use Native\Mobile\Events\Contracts\DispatchableFromNative;
use Native\Mobile\Plugins\PluginManifest;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->pluginPath = getenv('PLUGIN_PATH') ?: dirname(__DIR__);
    $this->manifestPath = $this->pluginPath.'/nativephp.json';
    $this->manifest = json_decode(file_get_contents($this->manifestPath), true);
});

describe('Plugin Manifest', function () {
    it('has a valid nativephp.json with the S5 namespace and Android-only platforms', function () {
        expect(file_exists($this->manifestPath))->toBeTrue();
        expect(json_last_error())->toBe(JSON_ERROR_NONE);
        expect($this->manifest['namespace'])->toBe('HomeSideVision');
        expect($this->manifest['platforms'])->toBe(['android']);
    });

    it('is accepted by PluginManifest::fromFile() for native:plugin:validate compatibility', function () {
        $manifest = PluginManifest::fromFile($this->manifestPath);

        expect($manifest->namespace)->toBe('HomeSideVision');
        expect($manifest->platforms)->toBe(['android']);
        expect($manifest->bridgeFunctions)->toHaveCount(4);
        expect($manifest->events)->toHaveCount(6);
        expect($manifest->android['min_version'] ?? null)->toBe(23);
        expect($manifest->ios['min_version'] ?? null)->toBe('13.0');
    });

    it('passes native:plugin:validate as an Android-only plugin with iOS contract metadata', function () {
        $exit = Artisan::call('native:plugin:validate', ['path' => $this->pluginPath]);
        $output = Artisan::output();

        expect($exit)->toBe(0);
        expect($output)->not->toContain('FAIL');
    });

    it('declares the four Android bridge functions without advertising iOS implementations', function () {
        $expected = [
            'Vision.Scan' => 'cloud.homeside.vision.VisionFunctions.Scan',
            'Vision.ScanImage' => 'cloud.homeside.vision.VisionFunctions.ScanImage',
            'Vision.RecognizeText' => 'cloud.homeside.vision.VisionFunctions.RecognizeText',
            'Vision.Cancel' => 'cloud.homeside.vision.VisionFunctions.Cancel',
        ];

        expect($this->manifest['bridge_functions'])->toHaveCount(4);

        $actual = [];
        foreach ($this->manifest['bridge_functions'] as $function) {
            expect($function)->toHaveKeys(['name', 'android', 'description']);
            expect($function)->not->toHaveKey('ios');
            expect($function['description'])->toBeString()->not->toBeEmpty();
            $actual[$function['name']] = $function['android'];
        }

        expect($actual)->toBe($expected);
    });

    it('declares the six native events and all exist as DispatchableFromNative', function () {
        $expected = [
            'HomeSide\\Vision\\Events\\CodeScanned',
            'HomeSide\\Vision\\Events\\CodesDetected',
            'HomeSide\\Vision\\Events\\ScanCancelled',
            'HomeSide\\Vision\\Events\\ScanFailed',
            'HomeSide\\Vision\\Events\\TextRecognized',
            'HomeSide\\Vision\\Events\\RecognitionFailed',
        ];

        expect($this->manifest['events'])->toEqualCanonicalizing($expected);

        foreach ($this->manifest['events'] as $event) {
            expect(class_exists($event))->toBeTrue("Event class {$event} does not exist");
            expect(is_subclass_of($event, DispatchableFromNative::class))->toBeTrue("{$event} must implement DispatchableFromNative");
        }
    });

    it('declares Android API 23+, camera permission and the required Gradle dependencies', function () {
        $android = $this->manifest['android'];

        expect($android['min_version'])->toBe(23);
        expect($android['permissions'])->toContain('android.permission.CAMERA');

        $dependencies = $android['dependencies']['implementation'] ?? [];
        expect($dependencies)->toBeArray();

        // ML Kit artifacts are selected per VISION_MLKIT_MODE by the post_compile hook.
        expect($dependencies)->not->toContain('com.google.mlkit:barcode-scanning:17.3.0');
        expect($dependencies)->not->toContain('com.google.mlkit:text-recognition:16.0.1');
        expect($dependencies)->not->toContain('com.google.guava:listenablefuture:1.0');

        // Full Guava provides ListenableFuture; the empty listenablefuture
        // artifact AndroidX pulls in wins version conflict resolution and has
        // no classes.
        expect($dependencies)->toContain('com.google.guava:guava:33.4.0-android');

        foreach ([
            'androidx.camera:camera-core',
            'androidx.camera:camera-camera2',
            'androidx.camera:camera-lifecycle',
            'androidx.camera:camera-view',
        ] as $artifact) {
            expect($dependencies)->toContain($artifact.':1.4.1');
        }

        foreach ($dependencies as $dependency) {
            expect($dependency)->toMatch('/^[a-z0-9_.-]+:[a-z0-9_.-]+:[^:]+$/');
        }
    });

    it('declares a post_compile hook for applying the ML Kit model mode', function () {
        expect($this->manifest['hooks']['post_compile'] ?? null)
            ->toBe('nativephp:vision:apply-mlkit-mode');
    });

    it('keeps iOS 13.0+ and camera usage metadata as contract information with no package dependencies', function () {
        $ios = $this->manifest['ios'];

        expect($ios['min_version'])->toBe('13.0');
        expect($ios['info_plist'])->toBeArray();
        expect($ios['info_plist']['NSCameraUsageDescription'] ?? null)->toBeString()->not->toBeEmpty();
        expect(strtolower($ios['info_plist']['NSCameraUsageDescription']))->toContain('camera');

        expect($ios['dependencies']['swift_packages'] ?? [])->toBe([]);
        expect($ios['dependencies']['pods'] ?? [])->toBe([]);
    });

    it('ships no Swift sources under resources/ios', function () {
        $root = $this->pluginPath.'/resources/ios';
        $swift = [];

        if (is_dir($root)) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if ($file->isFile() && $file->getExtension() === 'swift') {
                    $swift[] = $file->getPathname();
                }
            }
        }

        expect($swift)->toBe([]);
    });
});

describe('Composer Configuration', function () {
    it('has a valid nativephp-plugin composer.json', function () {
        $composerPath = $this->pluginPath.'/composer.json';
        expect(file_exists($composerPath))->toBeTrue();

        $composer = json_decode(file_get_contents($composerPath), true);

        expect(json_last_error())->toBe(JSON_ERROR_NONE);
        expect($composer['name'])->toBe('homeside/nativephp-vision');
        expect($composer['type'])->toBe('nativephp-plugin');
        expect($composer['license'])->toBe('MIT');
        expect($composer['require']['php'])->toBe('^8.2');
        expect($composer['require']['nativephp/mobile'])->toBe('^4.0');
        expect($composer['autoload']['psr-4']['HomeSide\\Vision\\'])->toBe('src/');
        expect($composer['autoload-dev']['psr-4']['Tests\\'])->toBe('tests/');
        expect($composer['extra']['laravel']['providers'])->toBe([VisionServiceProvider::class]);
        expect($composer['extra']['nativephp']['manifest'])->toBe('nativephp.json');
        expect($composer['require-dev'])->toHaveKeys([
            'pestphp/pest',
            'orchestra/testbench',
            'laravel/pint',
        ]);
    });

    it('registers a provider that maps to an existing file', function () {
        $composer = json_decode(file_get_contents($this->pluginPath.'/composer.json'), true);

        foreach ($composer['extra']['laravel']['providers'] as $provider) {
            $matched = false;

            foreach ($composer['autoload']['psr-4'] as $prefix => $path) {
                if (! str_starts_with($provider, $prefix)) {
                    continue;
                }

                $relative = str_replace('\\', '/', substr($provider, strlen($prefix)));
                $file = $this->pluginPath.'/'.rtrim($path, '/').'/'.$relative.'.php';

                if (file_exists($file)) {
                    $matched = true;
                    break;
                }
            }

            expect($matched)->toBeTrue("Provider {$provider} does not map to a file");
        }
    });
});

describe('PHP API surface', function () {
    it('exposes HomeSide\\Vision\\Vision as a Laravel facade', function () {
        expect(class_exists(Vision::class))->toBeTrue();
        expect(is_subclass_of(Vision::class, Facade::class))->toBeTrue();
    });

    it('exposes the VisionException error codes', function () {
        expect(VisionException::INVALID_ARGUMENTS)->toBe('INVALID_ARGUMENTS');
        expect(VisionException::FILE_NOT_FOUND)->toBe('FILE_NOT_FOUND');
    });

    it('documents the package with README, MIT license and docs', function () {
        expect(file_exists($this->pluginPath.'/README.md'))->toBeTrue();
        expect(file_exists($this->pluginPath.'/LICENSE'))->toBeTrue();
        expect(file_get_contents($this->pluginPath.'/LICENSE'))->toContain('MIT License');

        $docs = glob($this->pluginPath.'/docs/*.md');
        expect($docs)->toBeArray()->not->toBeEmpty();
    });

    it('ships the iOS implementation handoff document and changelog', function () {
        $handoff = $this->pluginPath.'/docs/ios-implementation.md';

        expect(file_exists($handoff))->toBeTrue();
        expect(trim(file_get_contents($handoff)))->not->toBeEmpty();
        expect(file_exists($this->pluginPath.'/CHANGELOG.md'))->toBeTrue();
    });
});
