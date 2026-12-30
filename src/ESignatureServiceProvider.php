<?php

declare(strict_types=1);

namespace ElePHPant\ESignature;

use ElePHPant\ESignature\Data\DumpCasters;
use Illuminate\Support\ServiceProvider;

final class ESignatureServiceProvider extends ServiceProvider
{
    private const CONFIG = __DIR__.'/../config/esignature.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'esignature');
        $this->app->singleton(ESignatureManager::class);

        // Here and not in boot(), so a dump() in the registration of another provider is masked too.
        DumpCasters::register();
    }

    public function boot(): void
    {
        if (filter_var($this->app->make('config')->get('esignature.webhooks.enabled'), FILTER_VALIDATE_BOOLEAN)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/webhooks.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([self::CONFIG => $this->app->configPath('esignature.php')], 'esignature-config');
        }
    }
}
