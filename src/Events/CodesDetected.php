<?php

namespace HomeSide\Vision\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Native\Mobile\Events\Contracts\DispatchableFromNative;

/**
 * Dispatched after Vision::scanImage() with every code found in the image.
 *
 * Payload: {id, path, codes: [{data, format}]}. When nothing is found, codes
 * is an empty list.
 */
class CodesDetected implements DispatchableFromNative
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<array{data: string, format: string}>  $codes
     */
    public function __construct(
        public string $path,
        public array $codes = [],
        public ?string $id = null,
    ) {}
}
