<?php

use HomeSide\Vision\Events\CodeScanned;
use HomeSide\Vision\Events\CodesDetected;
use HomeSide\Vision\Events\RecognitionFailed;
use HomeSide\Vision\Events\ScanCancelled;
use HomeSide\Vision\Events\ScanFailed;
use HomeSide\Vision\Events\TextRecognized;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Native\Mobile\Events\Contracts\DispatchableFromNative;

dataset('vision events', [
    'CodeScanned' => [CodeScanned::class, ['id', 'data', 'format']],
    'CodesDetected' => [CodesDetected::class, ['id', 'path', 'codes']],
    'ScanCancelled' => [ScanCancelled::class, ['id']],
    'ScanFailed' => [ScanFailed::class, ['id', 'reason']],
    'TextRecognized' => [TextRecognized::class, ['id', 'path', 'text', 'lines', 'width', 'height']],
    'RecognitionFailed' => [RecognitionFailed::class, ['id', 'reason']],
]);

it('implements DispatchableFromNative with the expected payload contract', function (string $class, array $fields) {
    expect(is_subclass_of($class, DispatchableFromNative::class))->toBeTrue();

    $reflection = new ReflectionClass($class);
    $constructorParams = array_map(
        fn (ReflectionParameter $p) => $p->getName(),
        $reflection->getConstructor()->getParameters(),
    );

    expect($constructorParams)->toEqualCanonicalizing($fields);

    $traits = class_uses($class);
    expect($traits)->toHaveKey(Dispatchable::class);
    expect($traits)->toHaveKey(SerializesModels::class);
})->with('vision events');

it('constructs CodeScanned from a native named payload', function () {
    $event = new CodeScanned(...['id' => 'scan-1', 'data' => 'https://example.com', 'format' => 'qr']);

    expect($event->id)->toBe('scan-1');
    expect($event->data)->toBe('https://example.com');
    expect($event->format)->toBe('qr');
});

it('constructs CodesDetected from a native named payload', function () {
    $event = new CodesDetected(...[
        'id' => 'image-1',
        'path' => '/tmp/photo.png',
        'codes' => [
            ['data' => 'ABC-123', 'format' => 'code128'],
            ['data' => 'https://example.com', 'format' => 'qr'],
        ],
    ]);

    expect($event->id)->toBe('image-1');
    expect($event->path)->toBe('/tmp/photo.png');
    expect($event->codes)->toBe([
        ['data' => 'ABC-123', 'format' => 'code128'],
        ['data' => 'https://example.com', 'format' => 'qr'],
    ]);
});

it('constructs ScanCancelled from a native named payload', function () {
    $event = new ScanCancelled(...['id' => 'scan-1']);

    expect($event->id)->toBe('scan-1');
});

it('constructs ScanFailed from a native named payload and exposes reason constants', function () {
    $event = new ScanFailed(...['id' => 'scan-1', 'reason' => ScanFailed::CAMERA_PERMISSION_DENIED]);

    expect($event->id)->toBe('scan-1');
    expect($event->reason)->toBe('CAMERA_PERMISSION_DENIED');
    expect([
        ScanFailed::CAMERA_PERMISSION_DENIED,
        ScanFailed::CAMERA_UNAVAILABLE,
        ScanFailed::BUSY,
        ScanFailed::FILE_NOT_FOUND,
        ScanFailed::UNREADABLE_IMAGE,
        ScanFailed::ERROR,
    ])->toBe([
        'CAMERA_PERMISSION_DENIED',
        'CAMERA_UNAVAILABLE',
        'BUSY',
        'FILE_NOT_FOUND',
        'UNREADABLE_IMAGE',
        'ERROR',
    ]);
});

it('constructs TextRecognized from a native named payload', function () {
    $lines = [
        ['text' => 'Hello', 'box' => ['x' => 1, 'y' => 2, 'width' => 30, 'height' => 10]],
        ['text' => 'World', 'box' => ['x' => 1, 'y' => 14, 'width' => 34, 'height' => 10]],
    ];

    $event = new TextRecognized(...[
        'id' => 'ocr-1',
        'path' => '/tmp/receipt.jpg',
        'text' => "Hello\nWorld",
        'lines' => $lines,
        'width' => 640,
        'height' => 480,
    ]);

    expect($event->id)->toBe('ocr-1');
    expect($event->path)->toBe('/tmp/receipt.jpg');
    expect($event->text)->toBe("Hello\nWorld");
    expect($event->lines)->toBe($lines);
    expect($event->width)->toBe(640);
    expect($event->height)->toBe(480);
});

it('constructs RecognitionFailed from a native named payload and exposes reason constants', function () {
    $event = new RecognitionFailed(...['id' => 'ocr-1', 'reason' => RecognitionFailed::UNREADABLE_IMAGE]);

    expect($event->id)->toBe('ocr-1');
    expect($event->reason)->toBe('UNREADABLE_IMAGE');
    expect([
        RecognitionFailed::FILE_NOT_FOUND,
        RecognitionFailed::UNREADABLE_IMAGE,
        RecognitionFailed::BUSY,
        RecognitionFailed::ERROR,
    ])->toBe([
        'FILE_NOT_FOUND',
        'UNREADABLE_IMAGE',
        'BUSY',
        'ERROR',
    ]);
});
