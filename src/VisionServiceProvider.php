<?php

namespace HomeSide\Vision;

use HomeSide\Vision\Commands\ApplyMlkitModeCommand;
use Illuminate\Support\ServiceProvider;

class VisionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(VisionBridge::class, function () {
            return new VisionBridge;
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                ApplyMlkitModeCommand::class,
            ]);
        }
    }
}
