<?php

namespace HomeSide\Vision\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Native\Mobile\Events\Contracts\DispatchableFromNative;

/**
 * Dispatched for each barcode/QR code recognized during a live Vision::scan().
 *
 * Payload: {id, data, format}.
 */
class CodeScanned implements DispatchableFromNative
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public string $data,
        public string $format,
        public ?string $id = null,
    ) {}
}
