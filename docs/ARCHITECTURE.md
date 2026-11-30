# Architecture

```
browser ──► bareos-webui (Laminas MVC) ──► Wizard module (www-data)
                                            │
                                            ├─ Director socket (logged-in user's console)
                                            │     reload, run, status, list/llist, delete, purge, truncate
                                            │
                                            ├─ sudo -n -u bareos  /usr/local/sbin/bareos-webui-confwriter
                                            │     JSON on stdin ─► JSON on stdout
                                            │     writes bareos-dir.d/*  and bareos-sd.d/device/*
                                            │     validates with bareos-dir -t / bareos-sd -t
                                            │
                                            └─ sudo -n  /usr/local/sbin/bareos-webui-restart-sd
                                                  bareos-sd -t && systemctl restart bareos-storage
```

## Repository layout

```
module/Wizard/                      Laminas module copied to /usr/share/bareos-webui/module/Wizard
  Module.php, autoload_classmap.php
  config/module.config.php          route /wizard[/:action], navigation, translator (domain "wizard")
  src/Wizard/Controller/WizardController.php
  src/Wizard/Model/WizardModel.php  Director commands and helper calls
  view/wizard/wizard/*.phtml        one view per screen
  language/pt_BR.po / pt_BR.mo      translations (gettext)
helper/bareos-webui-confwriter      privileged helper (PHP CLI)
helper/bareos-webui-restart-sd      Storage Daemon restart script (sh)
install.sh                          installer (idempotent)
tools/fix-webui-translations.sh     fixes the webui 25 gettext loader on PHP 8
tools/build-release.sh              builds dist/bareos-webui-wizard-<version>.tar.gz
tests/                              sandbox tests (Docker), view and translation checks
```

## Screens (controller actions)

| URL | Action | Required Command ACL |
|---|---|---|
| `/wizard` | `indexAction`: new backup (form → review → apply → reload → optional `run`) | `reload`; `run` for the immediate run |
| `/wizard/client` | `clientAction`: new client and connection test | `reload`, `status` |
| `/wizard/storage` | `storageAction`: list; create/remove locations | view: none; change: `reload`, `delete`, `purge` |
| `/wizard/delete` | `deleteAction`: delete only the job or the job and data | `reload`, `delete` (+ `purge`, `truncate` for data) |
| `/wizard/users` | `usersAction`: manage webui users | `reload`, `delete`, `purge` |

The controller opens one Director connection per request (`withDirector()`) and
closes it in `onDispatch()`. The webui shares the `director` service within a
request, so closing it early would empty later lists.

## Helper protocol

The helper reads one JSON object on stdin and always answers one JSON object:

```json
{"ok": true, ...}
{"ok": false, "error": "English message", "error_fmt": "...%s...", "error_args": [...], "error_label_args": [0]}
```

`error_fmt`/`error_args` let the webui translate the message; indexes in
`error_label_args` are labels (e.g. `fileset`) that are translated too.

| `mode` | Input | Effect |
|---|---|---|
| `preview` | `backup` or `client` | returns the configuration text, writes nothing |
| `apply` | `backup` or `client` | writes new files, `bareos-dir -t`, rollback on failure |
| `delete_plan` | `job` | what would be removed (files, FileSet/Schedule/Pool reuse) |
| `delete_config` | `job`, `remove_fileset`, `remove_schedule`, `remove_pool` | removes the files, validates, restores on failure |
| `delete_volume_files` | `volumes` | removes files of volumes no longer in the catalog |
| `delete_pool_record` | `pool` | deletes an unconfigured, empty pool from the catalog |
| `users_list` / `user_create` / `user_update` / `user_delete` | `name`, `level`, `password`, `description` | Director consoles in `bareos-dir.d/console` |
| `storage_list` / `storage_create` / `storage_delete` | `name`, `path`, `create_dir`, `description` | SD Device + Director Storage |

A `backup` payload may carry `database` (`engine` mysql|postgresql, `databases`,
`dump_dir`, `defaults_file`, `os_user`, `port`, `cleanup`) together with
`new_fileset.name`: the helper then builds the FileSet (only the dump
directory) and the Job's RunScripts itself. The dump script is generated from
validated fields only and sent gzip + base64 encoded over several RunScripts of
at most 900 characters, since the File Daemon silently truncates a command at
1000 characters.

The helper refuses to run as root. The Director `reload` (and the SD restart)
are done by the webui afterwards, so the Director's own Command ACL applies.

## Translations

The UI strings are English. The module registers its own gettext domain
(`wizard`) so it never overrides the webui's strings; views call
`$this->translate($s, 'wizard')` and the controller uses `tr()`. See
[CONTRIBUTING.md](../CONTRIBUTING.md#translations).

bareos-webui 25 ships a gettext loader whose header handling was commented out
for PHP 8, which also removed its `return`, so no translation is ever loaded.
`tools/fix-webui-translations.sh` restores it in a PHP 8 compatible way.
The `phparray` loader is not used because it fails on PHP 8 (`array_key_exists`
on `ArrayObject`).

## Design decisions

- **Helper instead of `configure add`:** `configure add` cannot write a FileSet
  `Include { }` block and is denied by the default `webui-admin` profile.
- **One file per resource:** everything the wizard creates lives in
  `bareos-dir.d/<type>/<name>.conf`, so it can be removed safely later.
- **Own pool per job:** Bareos volumes hold many jobs; a dedicated pool with
  `Maximum Volume Jobs = 1` is the only way to free space per job.
- **Own Media Type per location:** the Director picks devices by Media Type;
  sharing `File` between directories would let it look for a volume in the wrong place.
- **SD restart:** the Storage Daemon has no `reload`, so new devices need a
  restart, which is refused while any job is running or waiting.
