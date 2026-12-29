<?php

declare(strict_types=1);
ini_set('display_errors', '0');
if (PHP_SAPI !== 'cli' || $argc !== 4 || !in_array($argv[1], ['import', 'verify'], true)) {
    fwrite(STDERR, "Use Verify-BOS-Backup.cmd.\n");
    exit(1);
}
$mode = $argv[1];
$work = realpath($argv[2]);
$argument = $argv[3];
if (!$work || !is_dir($work.'/app') || !is_file($work.'/snapshot.json')) {
    fwrite(STDERR, "Recovery workspace is incomplete.\n");
    exit(1);
}
$statePath = $work.'/.restore-state.json';
$clientFile = $work.'/.restore-client.cnf';
$adminFile = $work.'/.restore-admin.cnf';
$adminPassword = getenv('BOS_VERIFY_ADMIN_PASSWORD');
putenv('BOS_VERIFY_ADMIN_PASSWORD');
unset($_ENV['BOS_VERIFY_ADMIN_PASSWORD'], $_SERVER['BOS_VERIFY_ADMIN_PASSWORD']);

function quotedOption(string $value): string
{
    return '"'.str_replace(["\\", '"', "\r", "\n"], ["\\\\", '\\"', '\\r', '\\n'], $value).'"';
}
function writePrivate(string $path, string $content): void
{
    if (file_put_contents($path, $content) === false) {
        throw new RuntimeException('Recovery file write failed.');
    }
}

function runAdminStatement(string $executable, string $configuration, string $sql, string $work): void
{
    $process = proc_open([
        $executable, '--defaults-extra-file='.$configuration,
        '--batch', '--skip-column-names', '--binary-mode',
    ], [
        0 => ['pipe', 'r'],
        1 => ['file', $work.'/.admin-output.log', 'w'],
        2 => ['file', $work.'/.admin-error.log', 'w'],
    ], $pipes, $work, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('MariaDB client could not be started.');
    }
    fwrite($pipes[0], $sql."\n");
    fclose($pipes[0]);
    if (proc_close($process) !== 0) {
        $log = (string) @file_get_contents($work.'/.admin-error.log');
        $number = preg_match('/ERROR\s+(\d+)/', $log, $match) ? (int) $match[1] : 0;
        $reason = match ($number) {
            1045, 1698 => 'MariaDB rejected the root account/password. Use the password set in the local MariaDB installer, not the BOS or GitHub password.',
            1044, 1142, 1227 => 'The local database administrator lacks permission to create the recovery database/account.',
            2002, 2003 => 'Cannot connect to local MariaDB at 127.0.0.1:3306. Check its Windows service.',
            2054, 2059 => 'The MariaDB client cannot load the required authentication plugin.',
            default => 'The MariaDB administrator command failed; its private diagnostics remain in the recovery folder.',
        };
        // Never print the raw SQL/client error log: it may include credentials.
        fwrite(STDERR, 'MariaDB diagnostic'.($number ? " [$number]" : '').': '.$reason."\n");
        throw new RuntimeException('MariaDB administrator command failed.');
    }
}

$stage = 'starting';
try {
    if ($mode === 'import') {
        if ($adminPassword === false || is_file($statePath)) {
            throw new RuntimeException('Missing administrator authentication or workspace already used.');
        }
        $executable = realpath($argument);
        if (!$executable || !is_file($work.'/database.sql')) {
            throw new RuntimeException('Import files missing.');
        }
        // No original application connection is loaded or used in this phase.
        $stage = 'local MariaDB root authentication';
        // Use the installed native MariaDB client rather than PHP's PDO root
        // authentication. It supports the server's installed authentication plugins.
        writePrivate($adminFile, "[client]\nprotocol=tcp\nhost=127.0.0.1\nport=3306\nuser=root\npassword="
            .quotedOption((string) $adminPassword)."\n");
        $adminPassword = null;
        // Read-only authentication probe before creating anything.
        runAdminStatement($executable, $adminFile, 'SELECT 1;', $work);

        $database = 'bosverify'.bin2hex(random_bytes(8));
        $password = bin2hex(random_bytes(24));
        // All identifiers and the new password are generated hex, never user SQL.
        $stage = 'creating isolated database and account';
        $state = ['database' => $database, 'username' => $database, 'password' => $password];
        writePrivate($statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        runAdminStatement($executable, $adminFile,
            "CREATE DATABASE $database CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
            ."CREATE USER '$database'@'127.0.0.1' IDENTIFIED BY '$password';\n"
            ."GRANT ALL PRIVILEGES ON $database.* TO '$database'@'127.0.0.1';",
            $work
        );
        unlink($adminFile);

        writePrivate($clientFile, "[client]\nprotocol=tcp\nhost=127.0.0.1\nport=3306\nuser="
            .quotedOption($database)."\npassword=".quotedOption($password)."\n");
        // Import as an account authorized ONLY on the new recovery database.
        $stage = 'importing with restricted recovery account';
        $process = proc_open([
            $executable, '--defaults-extra-file='.$clientFile,
            '--binary-mode', '--default-character-set=utf8mb4', $database,
        ], [
            0 => ['file', $work.'/database.sql', 'r'],
            1 => ['file', $work.'/.import-output.log', 'w'],
            2 => ['file', $work.'/.import-error.log', 'w'],
        ], $pipes, $work, null, ['bypass_shell' => true]);
        if (!is_resource($process) || proc_close($process) !== 0) {
            throw new RuntimeException('Recovery database import failed.');
        }

        $stage = 'preparing recovered local configuration';
        $envPath = $work.'/app/.env';
        $text = file_get_contents($envPath);
        if ($text === false || !preg_match('/^APP_KEY=.+$/m', $text)) {
            throw new RuntimeException('Original application key missing.');
        }
        $settings = [
            'APP_ENV' => 'local', 'APP_DEBUG' => 'false',
            'APP_URL' => 'http://127.0.0.1:8082',
            'APP_MAINTENANCE_DRIVER' => 'file',
            'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306',
            'DB_DATABASE' => $database, 'DB_USERNAME' => $database,
            'DB_PASSWORD' => $password, 'DB_URL' => '', 'DB_SOCKET' => '',
            'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'database',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'file',
            'SESSION_COOKIE' => $database, 'SESSION_DOMAIN' => 'null',
            'SESSION_SECURE_COOKIE' => 'false',
        ];
        foreach ($settings as $key => $value) {
            $text = preg_replace('/^(?:export[ \t]+)?'.preg_quote($key, '/').'[ \t]*=.*(?:\r?\n|$)/m', '', $text);
            if ($text === null) {
                throw new RuntimeException('Could not prepare isolated configuration.');
            }
            $text .= "\n$key=$value\n";
        }
        writePrivate($envPath, $text);
        echo "Imported into a new isolated recovery database. Original APP_KEY preserved; email disabled.\n";
    } else {
        $expectedCommit = trim($argument);
        $state = json_decode(file_get_contents($statePath), true, 512, JSON_THROW_ON_ERROR);
        if (!preg_match('/^bosverify[a-f0-9]{16}$/D', $state['database'] ?? '')) {
            throw new RuntimeException('Unexpected recovery database identifier.');
        }
        $stage = 'bootstrapping restored application';
        chdir($work.'/app');
        if (is_file('bootstrap/cache/config.php')) {
            throw new RuntimeException('Unexpected cached configuration.');
        }
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (!app()->environment('local')
            || config('database.default') !== 'mysql'
            || config('database.connections.mysql.database') !== $state['database']
            || config('database.connections.mysql.username') !== $state['username']
            || config('database.connections.mysql.host') !== '127.0.0.1'
            || config('database.connections.mysql.url')
            || config('mail.default') !== 'array'
            || config('queue.default') !== 'database') {
            throw new RuntimeException('Recovery app is not isolated.');
        }
        $snapshot = json_decode(file_get_contents($work.'/snapshot.json'), true, 512, JSON_THROW_ON_ERROR);
        $stage = 'checking restored table counts';
        $counts = [];
        foreach ($snapshot['row_counts'] as $table => $expected) {
            if (!in_array($table, ['users', 'clients', 'projects', 'project_tasks', 'workspace_documents', 'access_audit_events'], true)) {
                throw new RuntimeException('Unexpected table in backup metadata.');
            }
            $counts[$table] = Illuminate\Support\Facades\DB::table($table)->count();
            if ($counts[$table] !== (int) $expected) {
                throw new RuntimeException('Restored row count does not match backup.');
            }
        }
        $admin = App\Models\User::where('email', 'admin@aceguard.co.uk')->firstOrFail();
        if (!$admin->is_platform_admin) {
            throw new RuntimeException('Restored platform administrator not found.');
        }
        $stage = 'decrypting restored MFA fields';
        $mfaChecked = 0;
        foreach (App\Models\User::query()->cursor() as $user) {
            foreach (['two_factor_secret', 'two_factor_recovery_codes'] as $field) {
                $value = $user->getRawOriginal($field);
                if ($value) {
                    Laravel\Fortify\Fortify::currentEncrypter()->decrypt($value);
                    $mfaChecked++;
                }
            }
        }
        $stage = 'checking restored document contents';
        $disk = Illuminate\Support\Facades\Storage::disk('workspace_documents');
        $storage = realpath($disk->path(''));
        if (!$storage || config('filesystems.disks.workspace_documents.serve') !== false) {
            throw new RuntimeException('Private recovery storage configuration invalid.');
        }
        $prefix = rtrim($storage, '/\\').DIRECTORY_SEPARATOR;
        foreach ($snapshot['documents'] as $item) {
            $document = App\Models\WorkspaceDocument::findOrFail($item['id']);
            $file = realpath($disk->path($document->path));
            if ($document->path !== $item['path'] || !$file
                || strncasecmp($file, $prefix, strlen($prefix)) !== 0
                || !is_file($file) || filesize($file) !== (int) $item['size']
                || hash_file('sha256', $file) !== $item['sha256']) {
                throw new RuntimeException('Restored document does not match backup.');
            }
        }
        foreach (['login', 'planner.index', 'reports.index', 'workspace-documents.index'] as $route) {
            if (!Illuminate\Support\Facades\Route::has($route)) {
                throw new RuntimeException('Expected application route missing.');
            }
        }
        $stage = 'rendering restored login page';
        $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
        $request = Illuminate\Http\Request::create('http://127.0.0.1:8082/login', 'GET');
        $response = $kernel->handle($request);
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException('Restored login page did not render successfully.');
        }
        $kernel->terminate($request, $response);
        $report = [
            'verified_at_utc' => gmdate(DATE_ATOM), 'commit' => $expectedCommit,
            'database' => $state['database'], 'row_counts' => $counts,
            'documents_verified' => count($snapshot['documents']),
            'encrypted_mfa_fields_verified' => $mfaChecked,
            'login_page_status' => 200, 'working_database_modified' => false,
            'interactive_login_tested' => false,
        ];
        writePrivate($work.'/verification-report.json', json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
        echo 'Restored table counts match. Document contents verified: '.count($snapshot['documents']).".\n";
        echo "Platform administrator found. Encrypted MFA fields verified: $mfaChecked.\n";
        echo "Login page renders successfully. Interactive password/MFA sign-in was not exercised.\n";
        echo "ISOLATED RESTORE CHECK PASSED. Your working bos_local database was not used.\n";
    }
    $exitCode = 0;
} catch (Throwable $error) {
    $adminPassword = null;
    fwrite(STDERR, "Recovery check stopped at: $stage. Your working database was not targeted. Check the restricted recovery folder's import logs if present; do not publish them. Root authentication or database creation permissions may need checking if import did not start.\n");
    $exitCode = 1;
} finally {
    foreach ([$clientFile, $adminFile] as $temporary) {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}
exit($exitCode);
