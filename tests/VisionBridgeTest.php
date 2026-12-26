<?php

use HomeSide\Vision\Exceptions\VisionException;
use HomeSide\Vision\Vision;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->bridge = Native::fakeBridge();
});

function visionExceptionFrom(callable $callback): VisionException
{
    try {
        $callback();
    } catch (VisionException $e) {
        return $e;
    }

    throw new RuntimeException('Expected VisionException was not thrown.');
}

describe('Vision::scan()', function () {
    it('fires Vision.Scan with defaults and a generated correlation id', function () {
        $scan = Vision::scan();
        $scan->start();

        $calls = $this->bridge->callsTo('Vision.Scan');
        expect($calls)->toHaveCount(1);

        $payload = $calls[0]['params'];
        expect(array_keys($payload))->toBe(['id', 'formats', 'continuous', 'torch']);
        expect($payload['id'])->toBeString()->not->toBeEmpty();
        expect($payload['formats'])->toBe(['all']);
        expect($payload['continuous'])->toBeFalse();
        expect($payload['torch'])->toBeFalse();
    });

    it('passes every fluent option through to the payload', function () {
        $scan = Vision::scan()
            ->formats(['qr', 'ean13', 'code128'])
            ->continuous()
            ->torch(true)
            ->prompt('Scan the product barcode')
            ->id('scan-1');
        $scan->start();

        $this->bridge->assertCalled('Vision.Scan', function (array $p) {
            expect(array_keys($p))->toBe(['id', 'formats', 'continuous', 'torch', 'prompt']);
            expect($p['id'])->toBe('scan-1');
            expect($p['formats'])->toBe(['qr', 'ean13', 'code128']);
            expect($p['continuous'])->toBeTrue();
            expect($p['torch'])->toBeTrue();
            expect($p['prompt'])->toBe('Scan the product barcode');

            return true;
        });
    });

    it('defaults continuous() to true and torch() to true', function () {
        $scan = Vision::scan()->continuous()->torch();
        $scan->start();

        $this->bridge->assertCalled('Vision.Scan', function (array $p) {
            expect($p['continuous'])->toBeTrue();
            expect($p['torch'])->toBeTrue();

            return true;
        });
    });

    it('allows disabling continuous and torch', function () {
        $scan = Vision::scan()->continuous(false)->torch(false)->id('off');
        $scan->start();

        $this->bridge->assertCalled('Vision.Scan', function (array $p) {
            expect($p['continuous'])->toBeFalse();
            expect($p['torch'])->toBeFalse();

            return true;
        });
    });

    it('omits prompt when it is not supplied or explicitly null', function () {
        $a = Vision::scan()->id('a');
        $a->start();

        $b = Vision::scan()->prompt(null)->id('b');
        $b->start();

        $calls = $this->bridge->callsTo('Vision.Scan');
        expect($calls)->toHaveCount(2);
        expect($calls[0]['params'])->not->toHaveKey('prompt');
        expect($calls[1]['params'])->not->toHaveKey('prompt');
    });

    it('accepts gs1_databar as the documented future iOS-only extra', function () {
        $scan = Vision::scan()->formats(['qr', 'gs1_databar'])->id('gs1');
        $scan->start();

        $this->bridge->assertCalled('Vision.Scan', function (array $p) {
            expect($p['formats'])->toBe(['qr', 'gs1_databar']);

            return true;
        });
    });

    it('does not fire twice when start() is called more than once', function () {
        $scan = Vision::scan()->id('once');

        $scan->start();
        $scan->start();

        $this->bridge->assertCalledTimes('Vision.Scan', 1);
    });

    it('auto-starts on destruction when start() was never called', function () {
        $scan = Vision::scan()->formats(['qr'])->id('auto');
        unset($scan);

        $this->bridge->assertCalled('Vision.Scan', function (array $p) {
            expect($p['id'])->toBe('auto');

            return true;
        });
    });

    it('returns true when the bridge responds with success', function () {
        $this->bridge->respondTo('Vision.Scan', ['status' => 'success']);

        expect(Vision::scan()->id('ok')->start())->toBeTrue();
    });

    it('returns false when the bridge responds with an error', function () {
        $this->bridge->respondTo('Vision.Scan', ['status' => 'error']);

        expect(Vision::scan()->id('fail')->start())->toBeFalse();
    });

    it('returns false when the bridge returns no response', function () {
        expect(Vision::scan()->id('noresp')->start())->toBeFalse();
    });

    it('throws INVALID_ARGUMENTS for an unknown format without calling the bridge', function () {
        $e = visionExceptionFrom(fn () => Vision::scan()->formats(['qr', 'bogus']));

        expect($e->errorCode)->toBe(VisionException::INVALID_ARGUMENTS);
        expect($e->getMessage())->toContain('bogus');
        $this->bridge->assertNotCalled('Vision.Scan');
    });

    it('throws INVALID_ARGUMENTS for an empty format list', function () {
        $e = visionExceptionFrom(fn () => Vision::scan()->formats([]));

        expect($e->errorCode)->toBe(VisionException::INVALID_ARGUMENTS);
        $this->bridge->assertNotCalled('Vision.Scan');
    });

    it('throws INVALID_ARGUMENTS for non-string formats', function () {
        $e = visionExceptionFrom(fn () => Vision::scan()->formats(['qr', 123]));

        expect($e->errorCode)->toBe(VisionException::INVALID_ARGUMENTS);
        $this->bridge->assertNotCalled('Vision.Scan');
    });
});

describe('Vision::cancel()', function () {
    it('fires Vision.Cancel with an empty payload when no id is given', function () {
        Vision::cancel();

        $calls = $this->bridge->callsTo('Vision.Cancel');
        expect($calls)->toHaveCount(1);
        expect($calls[0]['params'])->toBe([]);
    });

    it('fires Vision.Cancel with the id when given', function () {
        Vision::cancel('scan-1');

        $this->bridge->assertCalled('Vision.Cancel', function (array $p) {
            expect($p)->toBe(['id' => 'scan-1']);

            return true;
        });
    });
});

describe('Vision::scanImage()', function () {
    beforeEach(function () {
        $this->image = tempnam(sys_get_temp_dir(), 'vision-image-');
    });

    afterEach(function () {
        if (isset($this->image) && is_file($this->image)) {
            @unlink($this->image);
        }
    });

    it('fires Vision.ScanImage with explicit path, formats and id', function () {
        Vision::scanImage($this->image, ['qr', 'ean13'], 'image-1');

        $calls = $this->bridge->callsTo('Vision.ScanImage');
        expect($calls)->toHaveCount(1);

        $payload = $calls[0]['params'];
        expect(array_keys($payload))->toBe(['id', 'path', 'formats']);
        expect($payload['id'])->toBe('image-1');
        expect($payload['path'])->toBe($this->image);
        expect($payload['formats'])->toBe(['qr', 'ean13']);
    });

    it('defaults formats to all and generates an id', function () {
        Vision::scanImage($this->image);

        $this->bridge->assertCalled('Vision.ScanImage', function (array $p) {
            expect($p['id'])->toBeString()->not->toBeEmpty();
            expect($p['path'])->toBe($this->image);
            expect($p['formats'])->toBe(['all']);

            return true;
        });
    });

    it('throws FILE_NOT_FOUND for a missing file without calling the bridge', function () {
        $missing = sys_get_temp_dir().'/vision-definitely-missing-'.bin2hex(random_bytes(4)).'.png';

        $e = visionExceptionFrom(fn () => Vision::scanImage($missing));

        expect($e->errorCode)->toBe(VisionException::FILE_NOT_FOUND);
        expect($e->getMessage())->toContain($missing);
        $this->bridge->assertNotCalled('Vision.ScanImage');
    });

    it('throws INVALID_ARGUMENTS for an empty path', function () {
        $e = visionExceptionFrom(fn () => Vision::scanImage(''));

        expect($e->errorCode)->toBe(VisionException::INVALID_ARGUMENTS);
        $this->bridge->assertNotCalled('Vision.ScanImage');
    });

    it('throws INVALID_ARGUMENTS for an invalid format without calling the bridge', function () {
        $e = visionExceptionFrom(fn () => Vision::scanImage($this->image, ['qr', 'nope']));

        expect($e->errorCode)->toBe(VisionException::INVALID_ARGUMENTS);
        $this->bridge->assertNotCalled('Vision.ScanImage');
    });

    it('throws INVALID_ARGUMENTS for an empty format list', function () {
        $e = visionExceptionFrom(fn () => Vision::scanImage($this->image, []));

        expect($e->errorCode)->toBe(VisionException::INVALID_ARGUMENTS);
        $this->bridge->assertNotCalled('Vision.ScanImage');
    });
});

describe('Vision::recognizeText()', function () {
    beforeEach(function () {
        $this->image = tempnam(sys_get_temp_dir(), 'vision-ocr-');
    });

    afterEach(function () {
        if (isset($this->image) && is_file($this->image)) {
            @unlink($this->image);
        }
    });

    it('fires Vision.RecognizeText with default languages, correction and id', function () {
        Vision::recognizeText($this->image);

        $calls = $this->bridge->callsTo('Vision.RecognizeText');
        expect($calls)->toHaveCount(1);

        $payload = $calls[0]['params'];
        expect(array_keys($payload))->toBe(['id', 'path', 'languages', 'languageCorrection']);
        expect($payload['id'])->toBeString()->not->toBeEmpty();
        expect($payload['path'])->toBe($this->image);
        expect($payload['languages'])->toBe(['es', 'en']);
        expect($payload['languageCorrection'])->toBeFalse();
    });

    it('passes custom languages, language correction and id through', function () {
        Vision::recognizeText($this->image, ['fr', 'de'], true, 'ocr-1');

        $this->bridge->assertCalled('Vision.RecognizeText', function (array $p) {
            expect($p['id'])->toBe('ocr-1');
            expect($p['path'])->toBe($this->image);
            expect($p['languages'])->toBe(['fr', 'de']);
            expect($p['languageCorrection'])->toBeTrue();

            return true;
        });
    });

    it('throws FILE_NOT_FOUND for a missing file without calling the bridge', function () {
        $missing = sys_get_temp_dir().'/vision-missing-ocr-'.bin2hex(random_bytes(4)).'.png';

        $e = visionExceptionFrom(fn () => Vision::recognizeText($missing));

        expect($e->errorCode)->toBe(VisionException::FILE_NOT_FOUND);
        expect($e->getMessage())->toContain($missing);
        $this->bridge->assertNotCalled('Vision.RecognizeText');
    });

    it('throws INVALID_ARGUMENTS for an empty path', function () {
        $e = visionExceptionFrom(fn () => Vision::recognizeText(''));

        expect($e->errorCode)->toBe(VisionException::INVALID_ARGUMENTS);
        $this->bridge->assertNotCalled('Vision.RecognizeText');
    });

    it('throws INVALID_ARGUMENTS for an empty language list', function () {
        $e = visionExceptionFrom(fn () => Vision::recognizeText($this->image, []));

        expect($e->errorCode)->toBe(VisionException::INVALID_ARGUMENTS);
        $this->bridge->assertNotCalled('Vision.RecognizeText');
    });

    it('throws INVALID_ARGUMENTS for blank or non-string languages', function () {
        $e1 = visionExceptionFrom(fn () => Vision::recognizeText($this->image, ['es', '']));
        expect($e1->errorCode)->toBe(VisionException::INVALID_ARGUMENTS);

        $e2 = visionExceptionFrom(fn () => Vision::recognizeText($this->image, ['es', 42]));
        expect($e2->errorCode)->toBe(VisionException::INVALID_ARGUMENTS);

        $this->bridge->assertNotCalled('Vision.RecognizeText');
    });
});

describe('Vision::mlkitMode()', function () {
    it('defaults to bundled when VISION_MLKIT_MODE is unset', function () {
        $previousEnv = $_ENV['VISION_MLKIT_MODE'] ?? null;
        $previousServer = $_SERVER['VISION_MLKIT_MODE'] ?? null;
        unset($_ENV['VISION_MLKIT_MODE'], $_SERVER['VISION_MLKIT_MODE']);
        putenv('VISION_MLKIT_MODE');

        try {
            expect(Vision::mlkitMode())->toBe('bundled');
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
    });

    it('reports unbundled when VISION_MLKIT_MODE is unbundled', function () {
        $previousEnv = $_ENV['VISION_MLKIT_MODE'] ?? null;
        $previousServer = $_SERVER['VISION_MLKIT_MODE'] ?? null;
        $_ENV['VISION_MLKIT_MODE'] = 'unbundled';
        $_SERVER['VISION_MLKIT_MODE'] = 'unbundled';
        putenv('VISION_MLKIT_MODE=unbundled');

        try {
            expect(Vision::mlkitMode())->toBe('unbundled');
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
    });
});

describe('Bridge isolation', function () {
    it('routes each API call to its own bridge function exactly once', function () {
        $path = tempnam(sys_get_temp_dir(), 'vision-iso-');

        try {
            $scan = Vision::scan()->id('iso-scan');
            $scan->start();
            Vision::cancel('iso-cancel');
            Vision::scanImage($path, ['qr'], 'iso-image');
            Vision::recognizeText($path, ['es'], false, 'iso-ocr');
        } finally {
            @unlink($path);
        }

        $this->bridge->assertCalledTimes('Vision.Scan', 1);
        $this->bridge->assertCalledTimes('Vision.ScanImage', 1);
        $this->bridge->assertCalledTimes('Vision.RecognizeText', 1);
        $this->bridge->assertCalledTimes('Vision.Cancel', 1);
    });
});
