<?php

declare(strict_types=1);

// Called only by Backup-BOS.ps1 after it restricts the destination folder ACL.
if (PHP_SAPI !== 'cli' || $argc !== 3) {
    fwrite(STDERR, "Use Backup-BOS.cmd to create a laptop backup.\n");
    exit(1);
}
ini_set('display_errors', '0');
require __DIR__.'/check-local.php';

$output = realpath($argv[1]);
$dumpExecutable = realpath($argv[2]);
$root = dirname(__DIR__, 2);
if (!$output || !$dumpExecutable || !is_dir($output)) {
    fwrite(STDERR, "Invalid backup destination or MariaDB dump executable.\n");
    exit(1);
}

$exitCode = 0;
$clientFile = $output.'/.dump-client.cnf';
$errorFile = $output.'/.dump-error.log';

function optionValue(string $value): string
{
    if (str_contains($value, "\0")) {
        throw new RuntimeException('Invalid database option.');
    }
    return '"'.str_replace(
        ["\\", '"', "\r", "\n"],
        ["\\\\", '\\"', '\\r', '\\n'],
        $value
    ).'"';
}

try {
    $connection = config('database.connections.mysql');
    if (!empty($connection['unix_socket'])) {
        throw new RuntimeException('Only local TCP connections are supported.');
    }
    $client = "[client]\nprotocol=tcp\n";
    foreach ([
        'host' => $connection['host'],
        'port' => (string) ($connection['port'] ?? 3306),
        'user' => $connection['username'],
        'password' => $connection['password'] ?? '',
    ] as $key => $value) {
        $client .= $key.'='.optionValue((string) $value)."\n";
    }
    if (file_put_contents($clientFile, $client) === false) {
        throw new RuntimeException('Cannot write temporary client configuration.');
    }

    // Array command arguments avoid shell interpretation; password stays off the command line.
    $command = [
        $dumpExecutable,
        '--defaults-extra-file='.$clientFile,
        '--single-transaction', '--quick', '--routines', '--triggers', '--events',
        '--hex-blob', '--default-character-set=utf8mb4',
        '--result-file='.$output.'/database.sql',
        'bos_local',
    ];
    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['file', $output.'/.dump-output.log', 'w'],
        2 => ['file', $errorFile, 'w'],
    ], $pipes, $root, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start MariaDB dump.');
    }
    fclose($pipes[0]);
    if (proc_close($process) !== 0
        || !is_file($output.'/database.sql')
        || filesize($output.'/database.sql') < 1) {
        throw new RuntimeException('MariaDB dump failed.');
    }

    $disk = Illuminate\Support\Facades\Storage::disk('workspace_documents');
    $storageRoot = realpath($disk->path(''));
    if (!$storageRoot) {
        throw new RuntimeException('Private document root missing.');
    }
    $prefix = rtrim($storageRoot, '/\\').DIRECTORY_SEPARATOR;
    $documents = [];
    foreach (App\Models\WorkspaceDocument::query()->orderBy('id')->cursor() as $document) {
        $file = realpath($disk->path($document->path));
        if (!$file || strncasecmp($file, $prefix, strlen($prefix)) !== 0
            || !is_file($file) || filesize($file) !== (int) $document->size) {
            throw new RuntimeException('A document is missing, invalid, or has an unexpected size.');
        }
        $hash = hash_file('sha256', $file);
        if ($hash === false) {
            throw new RuntimeException('Could not hash a document.');
        }
        $documents[] = [
            'id' => $document->id,
            'path' => $document->path,
            'size' => (int) $document->size,
            'sha256' => $hash,
        ];
    }
    $counts = [];
    foreach (['users', 'clients', 'projects', 'project_tasks', 'workspace_documents', 'access_audit_events'] as $table) {
        $counts[$table] = Illuminate\Support\Facades\DB::table($table)->count();
    }
    $snapshot = [
        'created_at_utc' => gmdate(DATE_ATOM),
        'database' => 'bos_local',
        'row_counts' => $counts,
        'documents' => $documents,
    ];
    if (file_put_contents(
        $output.'/snapshot.json',
        json_encode($snapshot, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n"
    ) === false) {
        throw new RuntimeException('Could not write backup metadata.');
    }
    echo 'Database exported; '.count($documents)." document(s) recorded for verification.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Backup export failed. Check the local database account's dump permissions and that every document exists. No complete backup was published. Temporary diagnostics, if any, remain in the restricted incomplete folder; do not upload them publicly.\n");
    $exitCode = 1;
} finally {
    if (is_file($clientFile)) {
        unlink($clientFile);
    }
}

exit($exitCode);
