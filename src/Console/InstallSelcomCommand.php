<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Console;

use Illuminate\Console\Command;

/**
 * Beginner-friendly setup command: publishes the Selcom config file
 * and reminds the developer which `.env` keys to configure.
 */
class InstallSelcomCommand extends Command
{
    protected $signature = 'selcom:install {--force : Overwrite existing published config file}';

    protected $description = 'Install and publish configuration for the Selcom PGW Laravel package';

    public function handle(): int
    {
        $this->components->info('Installing Selcom PGW for Laravel...');

        $this->call('vendor:publish', [
            '--tag' => 'selcom-config',
            '--force' => (bool) $this->option('force'),
        ]);

        $this->newLine();
        $this->components->info('Next steps:');
        $this->line('  1. Add your Selcom credentials to your .env file:');
        $this->line('     SELCOM_BASE_URL=https://apigwtest.selcommobile.com/v1');
        $this->line('     SELCOM_VENDOR=TILL123456');
        $this->line('     SELCOM_API_KEY=your-api-key');
        $this->line('     SELCOM_API_SECRET=your-api-secret');
        $this->line('  2. Run: php artisan migrate');
        $this->line('  3. Start your queue worker: php artisan queue:work');

        return self::SUCCESS;
    }
}
