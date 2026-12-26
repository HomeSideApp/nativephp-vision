<?php

namespace HomeSide\Vision\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Native\Mobile\Events\Contracts\DispatchableFromNative;

/**
 * Dispatched after Vision::recognizeText() with the OCR result.
 *
 * Payload: {id, path, text, lines: [{text, box: {x, y, width, height}}],
 * width, height}. Boxes and dimensions are in image pixel coordinates.
 */
class TextRecognized implements DispatchableFromNative
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<array{text: string, box: array{x: int|float, y: int|float, width: int|float, height: int|float}}>  $lines
     */
    public function __construct(
        public string $path,
        public string $text,
        public array $lines,
        public int $width,
        public int $height,
        public ?string $id = null,
    ) {}
}
