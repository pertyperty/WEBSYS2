# Operations, Backup, and Recovery

Operational procedures for running, backing up, restoring, and monitoring CheckPoint.

## Scheduling

Daily compliance history reconciliation and in-app expiry alerts are scheduled at `00:05 Asia/Manila`.
- **Local development:** run `php artisan schedule:work` from `main/` in a separate terminal.
- **Production:** configure the standard once-per-minute OS cron / task invoking `php artisan schedule:run`.
- Live compliance pages and expiry reports always calculate current status on read even if scheduling is paused.

## Backup Procedure

Back up the MySQL database, private credential files (`main/storage/app/private`), and `APP_KEY` together, outside this repository, with restricted directory permissions.

1. Stop writers/schedulers and enter maintenance mode (`php artisan down`).
2. From `main/` with MySQL 8 tools on `PATH` (password prompted privately):

```powershell
$checkpointBackupRoot = Join-Path $env:USERPROFILE ('CheckPointBackups\' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Path $checkpointBackupRoot -ErrorAction Stop | Out-Null
$checkpointBackupOwner = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
icacls.exe $checkpointBackupRoot /inheritance:r /grant:r "$($checkpointBackupOwner):(OI)(CI)F"
if ($LASTEXITCODE -ne 0) { throw 'Could not restrict backup access; stop before copying secrets.' }
mysqldump.exe --host=127.0.0.1 --port=3306 --user=checkpoint --password --single-transaction --no-tablespaces --set-gtid-purged=OFF --result-file="$checkpointBackupRoot\checkpoint.sql" checkpoint
if ($LASTEXITCODE -ne 0) { throw 'Database backup failed; do not treat this folder as a complete backup.' }
Compress-Archive -LiteralPath storage/app/private -DestinationPath "$checkpointBackupRoot\private-files.zip" -ErrorAction Stop
Copy-Item -LiteralPath .env -Destination "$checkpointBackupRoot\.env" -ErrorAction Stop
git rev-parse HEAD | Set-Content -LiteralPath "$checkpointBackupRoot\commit.txt" -ErrorAction Stop
Get-FileHash -Algorithm SHA256 -LiteralPath "$checkpointBackupRoot\checkpoint.sql", "$checkpointBackupRoot\private-files.zip" | Select-Object Path, Hash | ConvertTo-Json | Set-Content -LiteralPath "$checkpointBackupRoot\backup-hashes.json" -ErrorAction Stop
php artisan up
```

> Never commit or share backup folders — they contain credentials, sessions, and private credential attachments.

## Restore Procedure

Rehearse restores in a **separate database and checkout**:
1. Verify SHA-256 hashes from `backup-hashes.json`.
2. Import `checkpoint.sql` into a new empty MySQL database with a dedicated least-privilege account.
3. Extract `private-files.zip` into the recovery checkout's `main/storage/app/private`.
4. Restore `.env` keeping the original `APP_KEY`, updating `DB_*` and `APP_URL` to the recovery environment.
5. Install locked dependencies, clear config (`php artisan config:clear`), keep maintenance mode enabled (`php artisan down --no-interaction`), check `php artisan migrate:status`, and build assets (`npm run build`).
6. Invalidate restored sessions, reset links, and API tokens (so tokens revoked after the backup cannot become valid again):

```powershell
php artisan checkpoint:invalidate-restored-access --no-interaction
```

7. Bring the recovery instance up (`php artisan up --no-interaction`) and verify fresh login, a protected evidence download, historical audit views, role scoping, and rejection of old tokens.

## Operational Monitoring

Set `OPERATIONS_OWNER` and `OPERATIONS_BACKUP_DIRECTORY` in `main/.env`, then run from `main/`:

```powershell
php artisan checkpoint:verify-backup --no-interaction
php artisan checkpoint:operations-status --json --no-interaction
```

`checkpoint:operations-status` exits non-zero if scheduler, reconciliation, or backup evidence is missing, stale, or failed, or if unacknowledged application errors exist. Use `--acknowledge-error` after investigating an incident. Run monitoring from an independent OS task in addition to Laravel's scheduler.

## Operational Acceptance Tests

With MySQL 8 CLI tools (`mysqldump` and `mysql`) available on `PATH` (or configured via `MYSQL_CLIENT_BIN`) and PHP `zip` enabled, run from `main/`:

```powershell
php artisan test --compact tests/Feature/PasswordResetLogTest.php tests/Feature/InvalidateRestoredAccessTest.php tests/Feature/BackupRestoreTest.php
```

See [Implementation.md](Implementation.md#current-release-verification) for recorded acceptance and recovery rehearsal results.
