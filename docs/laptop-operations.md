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
Double-click Backup-BOS.cmd in the project folder, or run .\\Backup-BOS.cmd
from PowerShell. It requires a clean committed working tree.

The tool reads database credentials from the existing local configuration.
It does not ask for the database root password or put passwords on the command line.
It finds mariadb-dump.exe in PATH or the standard MariaDB Program Files folder.
Completed backups are stored under %USERPROFILE%\\BOS-Local-Backups in unique folders.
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

## Acceptance still required
Run the new backup tool on the laptop and inspect its completion output.
Use a current backup for an isolated recovery drill before declaring recovery complete.

## Verified evidence
Operator reported 80 tests passed (446 assertions) in isolated SQLite memory.
Planner and Reports pages loaded locally.
Operator confirmed upload, download/open and deletion of a 4,340.4 KB PDF.
Laptop backup execution and full isolated database restore are not yet verified.
Those checks do not establish current backup recoverability or email delivery.
