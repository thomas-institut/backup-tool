# backup-tool

`backup-tool` is a PHP command-line utility that creates timestamped backups of MySQL databases and files, and optionally removes old backup archives. It is intended to be run as root from a YAML configuration file.

## Requirements

- PHP 8.3 or later with the YAML (`ext-yaml`) and POSIX (`ext-posix`) extensions.
- Root privileges: the tool will not run as a non-root user.
- Bash at `/bin/bash`, and the system utilities `mysqldump`, `tar`, and `gzip`. Their default paths are `/usr/bin/mysqldump`, `/usr/bin/tar`, and `/usr/bin/gzip`; these can be overridden in the configuration. Docker is needed when a database entry specifies a container.
- An existing directory for each configured backup destination. The tool does not create these directories.

## Usage

Pass the YAML configuration file as the positional argument:

```sh
sudo ./backup-tool /etc/backup-tool.yml
```

Available options:

- `--dry-run` prints the commands that would be run without executing them. Configuration is still loaded and checked.
- `--silent` suppresses progress output and successful command stderr. Errors are always reported on stderr.
- `--version` prints the version and exits.

For example, preview a backup run with:

```sh
sudo ./backup-tool --dry-run /etc/backup-tool.yml
```

Each backup name includes the run start time in `YYYY-MM-DD-HHMMSS` form. MySQL backups are named `<name>-<timestamp>.sql.gz` when compressed and `<name>-<timestamp>.sql` otherwise. File archives use the name `<name>-<timestamp>.tar.gz`.

Cleanup recursively checks regular files in an item's backup directory whose names begin with its `name` (a literal prefix, not an archive-extension match). When `daysToKeep` is enabled, files more than the configured number of complete 24-hour periods old are selected first. Then, when `numberOfFilesToKeep` is enabled, only the newest remaining files by modification time are kept up to that maximum. Either setting can be `-1` to disable that criterion; both default to `-1`, which disables cleanup. Neither setting may be `0`. Cleanup does not follow or delete symbolic links or remove directories. `--dry-run` lists the paths that cleanup would delete without removing them.

## Configuration

The configuration is a YAML mapping. `title` is optional. Use `defaults` for settings shared by backup items, with `defaults.mysql` and `defaults.files` for database- and file-specific defaults. Each item can override inherited settings.

```yaml
title: Nightly backups

defaults:
  backupsPath: /var/backups
  compress: true
  gzip: /usr/bin/gzip
  daysToKeep: 30
  numberOfFilesToKeep: -1
  mysql:
    dbUser: backup
    dbPassword: change-me
    container: null
    mysqldump: /usr/bin/mysqldump
  files:
    tar: /usr/bin/tar

mysql:
  appdb:
    name: application-db
    dbName: appdb
    container: mariadb
  reporting:

files:
  system-config:
    name: system-config
    path: /etc
    daysToKeep: 7
  application: /srv/myapp
```

`backupsPath` must point to an existing directory. If an item has no `backupsPath` of its own or inherited from `defaults`, that item is skipped. In the example, both database items and both file items use `/var/backups`; `appdb` uses the archive name `application-db`, while `reporting` uses its item key as its archive name. The `files.application` string is shorthand for an item whose path is `/srv/myapp`.

Settings are interpreted as follows:

| Key | Meaning |
| --- | --- |
| `title` | Heading printed at the start of a non-silent run. Defaults to `Backup Tool`. |
| `defaults` | Shared defaults for `backupsPath`, `compress`, `gzip`, `daysToKeep`, and `numberOfFilesToKeep`. `backupsPath` has no built-in value; `compress` defaults to `true`, and both retention settings default to `-1` (keep backups indefinitely by that criterion). |
| `defaults.mysql` | Defaults for MySQL items, including `dbUser`, `dbPassword`, `container`, and `mysqldump`; shared backup settings can also be overridden here. `mysqldump` defaults to `/usr/bin/mysqldump`. |
| `defaults.files` | Defaults for file items, including `tar`; shared backup settings can also be overridden here. `tar` defaults to `/usr/bin/tar`. |
| `mysql` | Mapping of item keys to database settings. An item can set `name`, `dbName`, `backupsPath`, `daysToKeep`, `numberOfFilesToKeep`, `compress`, `gzip`, `dbUser`, `dbPassword`, `container`, and `mysqldump`. The item key is the default `name`, and `dbName` defaults to `name`. |
| `files` | Mapping of item keys to either a source path string or a settings mapping. A mapping can set `name`, `path`, `backupsPath`, `daysToKeep`, `numberOfFilesToKeep`, `compress`, `gzip`, and `tar`. The item key is the default `name`; `path` must be set for mapping-form items. Existing source paths are resolved from the process working directory and archived; missing paths are skipped. Relative backup destinations are resolved before the archive command changes directory. |
| `gzip` | Defaults to `/usr/bin/gzip`; used when compression is enabled. It can be set in shared defaults or overridden for an item. |

Names used to create backup files must be non-empty and cannot contain whitespace, `/`, NUL, `.` or `..`; other valid Unix filename characters are allowed. `daysToKeep` and `numberOfFilesToKeep` must each be `-1` or a positive integer; `0` is rejected to prevent deleting the backup just generated. Paths, database values, and executable paths are shell-quoted, so spaces and shell-special characters in those values are supported; NUL is not allowed. The `tar`, `gzip`, and `mysqldump` settings must each be a path to a single executable, not a command line with extra arguments. A Docker `container` must be a valid container name or ID. Cleanup treats the item name as a literal filename prefix. The tool reports command and item configuration failures even in silent mode, skips retention cleanup for an item whose backup command failed, continues processing other items, and exits with a nonzero status if any item fails.
