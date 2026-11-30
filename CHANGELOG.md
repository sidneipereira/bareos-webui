# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [1.5.0] - 2026-11-30

### Added
- **Database backups** in the New backup wizard (step 2, "Databases"): MySQL/MariaDB
  or PostgreSQL on a Linux client. Before each run the client dumps the
  databases (listed, or all except the system ones) into a directory, one
  compressed file per database (`<db>.sql.gz`; PostgreSQL: `<db>.dump` in custom
  format plus `globals.sql.gz` with roles and tablespaces), and the FileSet backs
  up that directory. A failed dump fails the job. Optional: an options file for
  MySQL/MariaDB credentials, system user and port for PostgreSQL, and removing
  the dumps from the client after the backup.
- The dump script is generated from validated fields only and is written as a
  comment above the Job. It is sent gzip + base64 encoded over several
  RunScripts, because the File Daemon silently cuts a command at 1000
  characters (the job would end "OK -- with warnings" without dumping); the
  helper refuses any command longer than 900 characters.
- Tests: `tests/test_database.sh` (helper), `tests/views_index.php` (form) and
  `tests/test_database_dump.sh` (dumps and restores against real MariaDB 11 and
  PostgreSQL 17 containers; `sh tests/run.sh dump`).

## [1.4.0] - 2026-11-16

### Added
- **Backup locations** tab: lists every Storage with its directory, file system
  (including the NFS source), free space, volumes stored and jobs using it.
- Create a location (Storage Daemon file `Device` + Director `Storage`, own Media
  Type `File-<name>`), optionally creating the directory.
- Remove a location that no job uses and that holds no volumes (files are kept).
- `bareos-webui-restart-sd`: fixed script (no arguments) that tests the Storage
  Daemon configuration and restarts it; refused by the webui while jobs run.
- The wizard's "Where to save" list shows the path of each location.

## [1.3.0] - 2026-11-16

### Added
- **Users** menu: create webui users (Director consoles), change level and
  password, delete. Levels: view (`webui-readonly`), view + create
  (`webui-admin`), view + create + delete (`webui-admin-wizard`, created if missing).
- Safeguards: no self-delete or self-downgrade, at least one full-level user is
  always kept, consoles with custom ACLs are shown but never changed.

### Changed
- "Delete backup" is only shown to users allowed to run `delete`.

## [1.2.0] - 2026-11-16

### Added
- **Own volumes for this backup** option in the wizard: dedicated pool
  `<job>-pool` with one volume per run, chosen retention and
  `Action On Purge = Truncate`, so deleting the job's data frees disk space.
- Deleting "the job and its data" also removes a pool used only by that job.

## [1.1.0] - 2026-11-16

### Added
- **Delete backup** tab with two modes: only the job, or the job and its data
  (exclusive volumes purged, deleted and removed from disk; shared volumes kept).
- Confirmation by typing the job name; refused while the job is running.

## [1.0.0] - 2026-11-16

### Added
- **New backup** 4-step wizard with review and optional immediate Full run.
- **New client** screen with the `Director { }` block for the client and a
  connection test.
- Privileged helper `bareos-webui-confwriter` (structured JSON input, never
  overwrites files, validates with `bareos-dir -t`, rolls back on failure).
- `install.sh` and sudo rule.
- English UI with Brazilian Portuguese (pt_BR) translation, own gettext domain.
- `tools/fix-webui-translations.sh` for the bareos-webui 25 / PHP 8 gettext loader bug.

[1.4.0]: ../../compare/v1.3.0...v1.4.0
[1.3.0]: ../../compare/v1.2.0...v1.3.0
[1.2.0]: ../../compare/v1.1.0...v1.2.0
[1.1.0]: ../../compare/v1.0.0...v1.1.0
[1.0.0]: ../../releases/tag/v1.0.0
