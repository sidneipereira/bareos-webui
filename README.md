# bareos-webui Wizard

[![License: AGPL-3.0](https://img.shields.io/badge/license-AGPL--3.0-blue.svg)](LICENSE)

*Resumo em português: [LEIAME.pt_BR.md](LEIAME.pt_BR.md)*

A module that adds a **Wizard** menu to bareos-webui (built and tested against 25.x):

- **New backup:** a 4-step wizard (identification → what to back up → when → destination), a review of the generated configuration, then creation. It can start a Full backup right away.
  - **Own volumes for this backup:** creates a pool used only by this job (`<job>-pool`) with one volume per run (`Maximum Volume Jobs = 1`, `Label Format = "<job>-"`, `Action On Purge = Truncate`) and a retention you choose. The job overrides `Pool` and the `Full/Differential/Incremental Backup Pool` that a JobDefs may set. With it, deleting the job's data later really frees the disk space.
  - **Databases (MySQL/MariaDB or PostgreSQL):** step 2 can back up databases of a Linux client instead of files. Before each run the File Daemon (as root, on the client) dumps the databases into a directory (default `/var/backups/bareos-db/<job>`) and the FileSet backs up that directory. See [Database backups](#database-backups).
- **New client:** adds the File Daemon to the Director, shows the `Director { }` block to paste on the client machine, and tests the connection.
- **Delete backup:** shows exactly what will be removed, asks you to type the job name, and lets you choose:
  - **Only the job:** removes the job configuration (and its FileSet/Schedule when no other job uses them). Backups already made stay restorable until their retention expires.
  - **The job and its data:** also deletes the job runs from the catalog. Volumes used **only** by this job are purged, deleted from the catalog and their files removed from disk. Volumes **shared** with other jobs are kept: this job's runs are removed from the catalog, but the space is only freed when the volume is recycled (a Bareos volume is one file holding many jobs). Use **Own volumes for this backup** when creating the job to be able to free space per job. A pool used only by the deleted job (such as `<job>-pool`) is removed together with the data, from the configuration and from the catalog; with "Only the job" it is kept, since it still holds the backups.

- **Backup locations:** shows where backups are saved (directory, file system and NFS source, free space, volumes stored, jobs using it) and lets you create and remove locations. A location is a Storage Daemon file Device (`Archive Device` = the directory, created if needed) plus the Director Storage pointing to it, each with its own Media Type (`File-<name>`). The wizard's "Where to save" list shows the path of each location. Creating or removing a location restarts the Storage Daemon (it has no reload), so it is refused while a backup is running; a location is only removed when no job uses it and it holds no volumes, and the files in its directory are never deleted. Other NFS shares or disks must first be mounted on the server.
- **Users** (separate menu): creates webui users (Director consoles), changes their level and password, and deletes them. Three levels, each mapped to a profile:

  | Level | Profile | Allows |
  |---|---|---|
  | View | `webui-readonly` (shipped with the webui) | sees jobs, clients, schedules, volumes and logs |
  | View + create | `webui-admin` (shipped with the webui) | also runs jobs, restores, creates backups and clients |
  | View + create + delete | `webui-admin-wizard` (created if missing) | also deletes backups and manages users |

  Only users of the last level can open **Users** and **Delete backup**. The permissions are enforced by the Director itself, not only by the menus. Safeguards: you cannot delete or downgrade the user you are logged in with, at least one user always keeps the full level, and consoles with a custom configuration (own ACLs, several profiles, e.g. `bareos-mon`) are shown but never changed.

Running jobs and restoring stay in the screens the webui already has (**Jobs → Run** and **Restore**).

The UI is written in English and translated through the webui translator (gettext), so it follows the language chosen at login. Translations shipped: **Brazilian Portuguese (pt_BR)**. The module uses its own text domain (`wizard`), so it never changes the webui's own strings.

To add a language, copy `module/Wizard/language/pt_BR.po` to `<locale>.po` (for example `de_DE.po`), translate the `msgstr` lines and compile it:

```bash
msgfmt -o module/Wizard/language/de_DE.mo module/Wizard/language/de_DE.po
```

### Translations not working at all? (bareos-webui 25 on PHP 8)

bareos-webui 25 ships a gettext loader whose header block was commented out to avoid a PHP 8 error, which also removed its `return` statement: **no translation file is ever loaded**, and the whole webui (not only this module) stays in English whatever language you pick at login. `tools/fix-webui-translations.sh` restores the block in a PHP 8 compatible way (backup kept, idempotent, `--revert` available):

```bash
sudo sh tools/fix-webui-translations.sh
```

A bareos-webui package upgrade overwrites the fixed file; run the script again if translations stop working.

## How it works

```
browser ──► bareos-webui (Wizard module, runs as www-data)
               │  lists, reload/run/status ──► Director (same session/login as the webui)
               └─ sudo -u bareos ──► /usr/local/sbin/bareos-webui-confwriter
                                       writes /etc/bareos/bareos-dir.d/<type>/<name>.conf
                                       validates with bareos-dir -t (removes everything on failure)
```

Why a helper instead of the Director's `configure add` command? `configure add` only writes flat directives. It cannot create a FileSet `Include { }` block, and the default `webui-admin` profile denies `configure`.

The helper:
- accepts only structured, validated fields (names, paths, list options), never free-form configuration text;
- never overwrites or deletes existing files;
- can only be run by the web server user, as `bareos`, through the rule in `/etc/sudoers.d/bareos-webui-wizard`.

## Installation

On the webui/Director server, as root. Get the tarball from `dist/` (or the
[Releases](https://github.com/sidneipereira/bareos-webui/releases) page), or clone
the repository (`git clone https://github.com/sidneipereira/bareos-webui.git`
and run `install.sh` from it):

```bash
tar -xzf bareos-webui-wizard-1.5.0.tar.gz
sudo apt install php-cli sudo                  # RHEL: dnf install php-cli sudo
sudo sh bareos-webui-wizard-1.5.0/install.sh
sudo sh bareos-webui-wizard-1.5.0/tools/fix-webui-translations.sh   # optional, see Translations
```

Reload the webui in your browser. The **Wizard** menu appears next to **Analytics**.

The installer:
1. copies the module to `/usr/share/bareos-webui/module/Wizard`;
2. adds `'Wizard'` to `/usr/share/bareos-webui/config/application.config.php` (backup saved as `.bak-wizard`);
3. installs the helper as `/usr/local/sbin/bareos-webui-confwriter` and the Storage Daemon restart script as `/usr/local/sbin/bareos-webui-restart-sd` (fixed, no arguments);
4. creates the sudo rules (checked with `visudo`): the web server may run the helper as `bareos` and the restart script as root, nothing else;
5. checks that user `bareos` can write to `bareos-dir.d/{client,fileset,schedule,job}`;
6. runs a helper test that writes nothing.

> **After upgrading the `bareos-webui` package, run `install.sh` again.** The upgrade overwrites `application.config.php` and the menu disappears. Backups created with the wizard are not affected.

## Database backups

Step 2 of **New backup** → **Databases (MySQL/MariaDB or PostgreSQL)**. The wizard creates a FileSet with only the dump directory (no compression: the dumps are already compressed) and adds RunScripts to the Job that dump the databases on the client before each run.

| | MySQL / MariaDB | PostgreSQL |
|---|---|---|
| Files | `<db>.sql.gz` (`mariadb-dump`/`mysqldump --single-transaction --routines --triggers --events`) | `<db>.dump` (`pg_dump -Fc`) and `globals.sql.gz` (`pg_dumpall --globals-only`: roles, tablespaces) |
| "All databases" | every database except `information_schema`, `performance_schema`, `sys` | every database that accepts connections, except templates |
| Login | root through the local socket (default on Debian/Ubuntu), or an **options file** on the client (`[client]` with `user`, `password`, `host`, `port`), readable only by root | runs as a **system user** (default `postgres`, peer authentication) with `runuser`; optional **port** |
| Restore | `zcat <db>.sql.gz \| mysql` | `pg_restore -C -d postgres <db>.dump` (create roles first: `zcat globals.sql.gz \| psql`) |

- **Linux clients only**, with `bash`, `gzip`, `base64` and the database client tools installed. The File Daemon must run as root (the default).
- A dump that fails (database missing, wrong credentials, server down) **fails the job**. Each run dumps everything again, so Incremental and Full have the same size; "Full every day" is the simplest schedule.
- Optional: remove the dumps from the client after the backup (another RunScript, run also when the job fails). Otherwise the latest dumps stay on the client, readable only by root (directory `0700`, files `0600`).
- How it is sent: the File Daemon cuts a RunScript command at **1000 characters without any error** (the job then ends "OK -- with warnings" without dumping anything). So the script, generated only from validated fields, travels gzip + base64 encoded over several RunScripts of at most 900 characters: the first ones write it to `<dir>/.wizard-dump.b64`, the last one decodes, runs and removes it. The readable script is written as a comment above the Job in `job/<name>.conf`, and shown in the review step.
- MyISAM tables are not dumped in a consistent snapshot (`--single-transaction` only covers InnoDB).

## Requirements

- A webui user whose Command ACL allows `reload`, `run` and `status`. The default `webui-admin` profile does.
- For **Delete backup → the job and its data**, the user also needs `delete`, `purge` and `truncate`. The default `webui-admin` profile denies `delete` and `purge`; without them only "Only the job" is offered. To allow them without editing the packaged profile, create a copy and assign it to the user:

  ```bash
  cd /etc/bareos/bareos-dir.d
  sed -e 's/^\(\s*Name\s*=\s*\)"\?webui-admin"\?/\1webui-admin-wizard/' \
      -e '/CommandACL/ s/!delete, //; /CommandACL/ s/!purge, //' \
      profile/webui-admin.conf > profile/webui-admin-wizard.conf
  chown bareos:bareos profile/webui-admin-wizard.conf
  # then set "Profile = webui-admin-wizard" in console/<your user>.conf
  sudo -u bareos bareos-dir -t && echo reload | bconsole
  ```

  Note that such a user can then also run `delete`/`purge` from the webui Console. Log in again after changing the profile.
- `php-cli` and `sudo` on the server.

## Troubleshooting

| Symptom | Fix |
|---|---|
| The "Wizard" menu does not show up | Check that `'Wizard'` is in `application.config.php` (run `install.sh` again) and reload the page. |
| "Helper failed: sudo: a password is required" | The sudo rule does not match the web server user. Check `/etc/sudoers.d/bareos-webui-wizard` and run `WEB_USER=<user> sh install.sh`. |
| "Permission denied creating ..." | `chown bareos:bareos /etc/bareos/bareos-dir.d/{client,fileset,schedule,job}` |
| "Configuration rejected by bareos-dir -t" | The message shows the Bareos error; nothing was written. |
| RHEL/Rocky with SELinux: the helper does not run | Look for denials with `ausearch -m avc -ts recent` and build a local policy module with `audit2allow -M bareos-wizard`. (Not relevant on Debian/Ubuntu.) |
| Client added, but the connection test fails | Copy the `Director { }` block to the client, restart `bareos-fd` and open TCP port 9102. |
| Database job fails with `mysqldump/mariadb-dump not found`, `runuser not found` or `Access denied` | Install the client tools on the client machine; for MySQL/MariaDB without root socket login, set an options file (`[client]` user/password, `chmod 600`). The job log shows the error of the dump. |
| Database job fails with `Permission denied` on the dump directory | The File Daemon must run as root on the client (default `bareos-fd` service). |
| XXH128 rejected | Only available from Bareos 22. Choose MD5. |
| "The job and its data" is greyed out | The user's profile denies `delete`/`purge`; see Requirements. Log in again after changing it. |
| "The job ... is not defined in its own file" | Only jobs defined alone in `bareos-dir.d/job/<name>.conf` can be deleted here (all jobs created by the wizard are). |
| "Could not create ...: user bareos has no permission" (new location) | Create the directory as root and give it to bareos: `mkdir -p <dir> && chown bareos:bareos <dir>`, then create the location again. |
| Location created but the Storage Daemon did not restart | Run `systemctl restart bareos-storage` and check `journalctl -u bareos-storage`. |
| Space not freed after deleting data | The job's data was on a volume shared with other jobs; it is freed when that volume is recycled. |
| Texts in English although the webui is in another language | Run `tools/fix-webui-translations.sh` (see above). If only the wizard stays in English, there is no `language/<locale>.mo` for that language yet. |

## Uninstall

```bash
sudo rm -rf /usr/share/bareos-webui/module/Wizard /usr/local/sbin/bareos-webui-confwriter /usr/local/sbin/bareos-webui-restart-sd /etc/sudoers.d/bareos-webui-wizard
sudo sed -i "/'Wizard'/d; s/'Api',$/'Api'/" /usr/share/bareos-webui/config/application.config.php
```

Resources created with the wizard (jobs, filesets, …) stay in `/etc/bareos/bareos-dir.d/`. To remove one, delete its `.conf` file and run `reload` in bconsole.

## Documentation

| Document | Content |
|---|---|
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | components, screens and required ACLs, helper JSON protocol, design decisions |
| [SECURITY.md](SECURITY.md) | privilege model, safety rules, reporting vulnerabilities |
| [CONTRIBUTING.md](CONTRIBUTING.md) | development setup, tests, translations, releases |
| [CHANGELOG.md](CHANGELOG.md) | changes per version |

## Compatibility

Tested with Bareos 25.1 (Director, Storage Daemon and webui) on Ubuntu with
PHP 8.5, file storage on local disk and NFS. The code passes PHP 8.1 and 8.3
lint. Other distributions should work if paths are the standard ones
(`/etc/bareos`, `/usr/share/bareos-webui`, `bareos-storage.service`).

## License

[AGPL-3.0](LICENSE), the same license as bareos-webui. This project is not
affiliated with Bareos GmbH & Co. KG; "Bareos" is their trademark.
