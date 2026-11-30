# Security

This module lets web users change the Bareos configuration and delete backups,
so it is built around a small, explicit privilege boundary.

## Privilege model

| Component | Runs as | Can do |
|---|---|---|
| Wizard module (PHP, inside bareos-webui) | web server user (`www-data`) | talk to the Director with the logged-in user's console; run the two commands below through sudo |
| `/usr/local/sbin/bareos-webui-confwriter` | `bareos` (via `sudo -n -u bareos`) | write/remove resource files under `/etc/bareos/bareos-dir.d` and `bareos-sd.d/device`, delete volume files of purged volumes, create location directories |
| `/usr/local/sbin/bareos-webui-restart-sd` | `root` (via sudo, no arguments) | `bareos-sd -t` and `systemctl restart bareos-storage` |

The sudo rule (`/etc/sudoers.d/bareos-webui-wizard`) allows exactly these two
commands and nothing else.

## Rules the code follows

- **Authorization is enforced by the Director.** Every action first checks the
  logged-in user's Command ACL (`reload`, `run`, `delete`, `purge`, …) and the
  Director refuses commands the profile denies. Menus are only hidden as a convenience.
- **No free-form configuration.** The helper receives JSON with names, paths and
  list options. Each field is validated with a strict regular expression
  (no quotes, `;`, `@`, control characters or newlines), so a value cannot
  open a new resource or include a file.
- **Never overwrite.** New files are created only if they do not exist. Every
  write is validated with `bareos-dir -t` (and `bareos-sd -t` for locations);
  on failure all files of that operation are removed or restored.
- **Only files the module understands are changed.** Resources defined together
  with others in one file, consoles with their own ACLs, or storages with custom
  settings are shown read-only.
- **Volume files** are only deleted when the volume is gone from the catalog and
  the file lies directly in an `Archive Device` directory of the Storage Daemon.
- **Location directories** must be absolute, clean paths outside system
  directories (`/bin`, `/boot`, `/dev`, `/etc`, `/lib*`, `/proc`, `/root`,
  `/run`, `/sbin`, `/snap`, `/sys`, `/usr`, `/var`, `/tmp`; except
  `/var/lib/bareos/storage`). Removing a location never deletes files.
- **Requests** are POST-only for changes and go through the webui's same-origin
  check. All output in the views is HTML-escaped.

## Known trade-offs

- A user with the "view + create + delete" level may run `delete` and `purge`
  from the webui Console as well.
- Users are created with the Director's plain-text console password storage,
  the same as consoles created by hand.

## Reporting a vulnerability

Please do **not** open a public issue. Use GitHub's private vulnerability
reporting ("Security" tab → "Report a vulnerability") with the steps to reproduce,
the affected version and the Bareos/PHP versions.
