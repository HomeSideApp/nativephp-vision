<?php

namespace HomeSide\Vision\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Native\Mobile\Events\Contracts\DispatchableFromNative;

/**
 * Dispatched when the user closes the live scanner or cancels a scan.
 *
 * Payload: {id}.
 */
class ScanCancelled implements DispatchableFromNative
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ?string $id = null,
    ) {}
}
