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
This launcher has been prepared for Windows; operator execution remains pending.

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
A backup procedure and an isolated restore check for the current laptop
remain outstanding; a GitHub push alone does not back up client data.

## Acceptance still required
Upload a harmless PDF larger than 2 MiB and no larger than 10 MiB.
Download and open it, then delete it and verify the document count.
Verify startup after stopping the previous server.
Use a current backup for an isolated recovery drill before declaring recovery complete.

## Verified evidence
Operator reported 80 tests passed (446 assertions) in isolated SQLite memory.
Planner and Reports pages loaded locally.
Those checks do not establish current backup recoverability or email delivery.
