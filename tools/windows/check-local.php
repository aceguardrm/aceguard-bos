<?php

// Read-only checks for the laptop launcher. Never print credentials.
declare(strict_types=1);

$root = dirname(__DIR__, 2);
if (is_file($root.'/bootstrap/cache/config.php')) {
    fwrite(STDERR, "Cached configuration exists. Run php artisan config:clear before local startup.\n");
    exit(1);
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
try {
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $url = parse_url((string) config('app.url'));
    if (!app()->environment('local')
        || !in_array($url['host'] ?? '', ['127.0.0.1', 'localhost'], true)
        || config('database.default') !== 'mysql'
        || !in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)
        || config('database.connections.mysql.database') !== 'bos_local'
        || config('database.connections.mysql.url')
        || config('mail.default') !== 'array'
        || config('queue.default') !== 'database'
        || !config('app.key')) {
        throw new \RuntimeException('Local configuration checks failed.');
    }
    \Illuminate\Support\Facades\DB::select('SELECT 1');
    if (!\Illuminate\Support\Facades\Schema::hasTable('workspace_documents')) {
        throw new \RuntimeException('Document table missing.');
    }
    $disk = \Illuminate\Support\Facades\Storage::disk('workspace_documents');
    if (config('filesystems.disks.workspace_documents.serve') !== false
        || !is_dir($disk->path('')) || !is_writable($disk->path(''))) {
        throw new \RuntimeException('Private document folder is missing or not writable.');
    }
    echo "Local database and configuration checks passed. Email delivery disabled.\n";
} catch (\Throwable $error) {
    fwrite(STDERR, "Local startup checks failed. Check MariaDB is running, bos_local exists, private storage is writable, and .env uses local settings. No settings were changed.\n");
    exit(1);
}
