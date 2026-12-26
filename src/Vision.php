<?php

namespace HomeSide\Vision;

use Illuminate\Support\Facades\Facade;

/**
 * @method static PendingScan scan()
 * @method static void cancel(?string $id = null)
 * @method static void scanImage(string $path, array $formats = ['all'], ?string $id = null)
 * @method static void recognizeText(string $path, array $languages = ['es', 'en'], bool $languageCorrection = false, ?string $id = null)
 * @method static string mlkitMode()
 *
 * @see VisionBridge
 */
class Vision extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return VisionBridge::class;
    }
}
