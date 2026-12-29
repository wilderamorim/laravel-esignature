<?php

declare(strict_types=1);

namespace ElePHPant\ESignature;

use Illuminate\Support\ServiceProvider;

final class ESignatureServiceProvider extends ServiceProvider
{
    private const CONFIG = __DIR__.'/../config/esignature.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'esignature');
        $this->app->singleton(ESignatureManager::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([self::CONFIG => $this->app->configPath('esignature.php')], 'esignature-config');
        }
    }
}
