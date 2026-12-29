# BOS laptop operation

Target: Windows laptop, MariaDB database bos_local, PHP from Laravel Herd.
Public hosting is deferred.

## Start and stop
Double-click Start-BOS.cmd in the project folder.
Keep its terminal open; Ctrl+C stops the server.
The launcher binds only to 127.0.0.1:8081, checks the local database and private
document storage, and applies upload_max_filesize=10M and post_max_size=12M
to the actual PHP web-server process. Do not run a second server on that port.
MariaDB must already be running.
Operator confirmed the corrected launcher opens the login page and the dashboard.

## Local settings
Preserve the restored APP_KEY. Never generate a replacement key for this database.
Use APP_ENV=local, APP_DEBUG=false, APP_URL=http://127.0.0.1:8081,
DB_CONNECTION=mysql, DB_HOST=127.0.0.1, DB_DATABASE=bos_local and an empty DB_URL.
Keep the dedicated database account in .env.
Use MAIL_MAILER=array and QUEUE_CONNECTION=database. Do not run a queue worker.
Invitations and password-reset emails are not delivered in this local setup.
Use SESSION_SECURE_COOKIE=false for localhost HTTP.
Never commit .env, database exports, recovery codes or uploaded client documents.

## Backup requirements
The old server backups do not include new laptop edits.
A current recovery point needs a matching MariaDB dump, .env including its
original APP_KEY, storage/app, the current Git commit and code history.
Keep these outside the project and web root, restrict access, and retain a
second protected copy off the laptop.
Stop application writes while capturing database and files.
Do not overwrite an existing recovery point.
## Create a current laptop backup
Stop BOS with Ctrl+C in its server window, leaving MariaDB running.
Do not run queue workers or other tools that write the BOS database during backup.
Double-click Backup-BOS.cmd in the project folder, or run .\Backup-BOS.cmd
from PowerShell. It requires a clean committed working tree.

The tool reads database credentials from the existing local configuration.
It does not ask for the database root password or put passwords on the command line.
It finds mariadb-dump.exe in PATH or the standard MariaDB Program Files folder.
Completed backups are stored under %USERPROFILE%\BOS-Local-Backups in unique folders.
Each folder is restricted to the current Windows user and SYSTEM before secrets are written.
This is access control, not encryption.

Each backup includes:
- Compressed database dump, verified against its uncompressed SHA256.
- .env with the original APP_KEY, storage/app and built frontend assets.
- Git history bundle and deployed commit.
- Table counts and document hashes in snapshot.json.
- SHA256SUMS for all backup components.

The archive is extracted privately to check its actual document bytes and .env.
Only a completed backup is renamed from its .incomplete folder.
On failure, the restricted incomplete folder is retained for diagnosis.
Do not treat it as a usable recovery point or upload its private files here.
Existing backups are never pruned or overwritten by this tool.
Restart BOS using Start-BOS.cmd when the backup finishes.

A full isolated database restore check remains outstanding.
Do not restore over bos_local for testing. A GitHub push alone does not back up client data.

## Isolated recovery check
Run Verify-BOS-Backup.cmd from the project folder.
By default it selects the newest completed backup in BOS-Local-Backups.
To select a specific recovery point, run:
.\Verify-BOS-Backup.cmd -BackupPath "C:\Users\mbang\BOS-Local-Backups\backup-20261229T000502Z-b5d42278"

This rechecks the backup manifest, recovers its exact code commit and files into
a restricted new folder under %USERPROFILE%\BOS-Restore-Checks, and asks for the
LOCAL MariaDB root password in a masked prompt. Never send this password in chat.
Root is used only to create a randomly named recovery database and account.
The SQL dump is imported using that account, restricted to the recovery database.
The working bos_local database and working project configuration are not imported into or edited.

The recovered application preserves the original APP_KEY, uses the isolated
database, disables mail, and starts no queue worker. Locked PHP dependencies
are installed separately with Composer scripts and plugins disabled; downloads
may require an internet connection. Do not run migrations or key:generate.
The verifier checks table counts, administrator status, MFA-field decryption,
document bytes, expected routes and HTTP-kernel rendering of the login page.
It does not exercise interactive password/MFA sign-in.

Successful output ends with ISOLATED RESTORE CHECK PASSED and RESTORE VERIFIED.
verification-report.json is saved in the restricted recovery folder.
The recovery database/account and folder remain for review; no automatic cleanup
or deletion of an existing database is performed. On failure, retain the folder
for diagnosis. Never publish its .env, state file, import logs or database contents.

## Acceptance still required
Run the isolated recovery tool and inspect its final output.
Keep a protected second copy of the backup off the laptop.

## Verified evidence
Operator reported 80 tests passed (446 assertions) in isolated SQLite memory.
Planner and Reports pages loaded locally.
Operator confirmed upload, download/open and deletion of a 4,340.4 KB PDF.
On 29 December 2026 the operator confirmed Backup-BOS.cmd succeeded at commit bdd4414.
Recovery point: backup-20261229T000502Z-b5d42278. All component checksums passed,
code bundle verification passed, and the single archived document matched its original.
The isolated restore tool is implemented but has not yet been executed on the laptop.
Those checks do not establish current backup recoverability or email delivery.
