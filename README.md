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

Each backup name includes the run start time in `YYYY-MM-DD-HHMMSS` form. MySQL backups are named `<name>-<timestamp>.sql.gz` when compressed and `<name>-<timestamp>.sql` otherwise. File archives are named `<name>-<timestamp>.tar.gz` when compressed and `<name>-<timestamp>.tar` otherwise.

Cleanup recursively checks regular files in an item's backup directory whose names begin with its `name` (a literal prefix, not an archive-extension match). When `daysToKeep` is enabled, files more than the configured number of complete 24-hour periods old are selected first. If `keepChangedFilesOnly` is enabled, the remaining files are sorted newest first and each is compared with the next older file; when adjacent contents match, the newer file is selected for deletion. File sizes are compared first, and equal-sized files are compared by SHA-256. Hashes are cached under `hashCachePath` (default `/tmp`) in `.backup-tool.hash.*` files keyed by file path, name, modification time, and size; the corresponding cache is removed when a backup is deleted. Finally, when `numberOfFilesToKeep` is enabled, only the newest remaining files by modification time are kept up to that maximum. Either numeric setting can be `-1` to disable that criterion; both default to `-1`, which disables those criteria. Neither numeric setting may be `0`, and `keepChangedFilesOnly` defaults to `false`. Cleanup does not follow or delete backup symlinks or remove directories. Successful deletion output includes its reason. `--dry-run` lists paths and reasons without deleting backups or writing hash-cache files.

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
  keepChangedFilesOnly: false
  hashCachePath: /tmp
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
| `defaults` | Shared defaults for `backupsPath`, `compress`, `gzip`, `daysToKeep`, `numberOfFilesToKeep`, `keepChangedFilesOnly`, and `hashCachePath`. `backupsPath` has no built-in value; `compress` defaults to `true`, numeric retention settings default to `-1`, `keepChangedFilesOnly` defaults to `false`, and `hashCachePath` defaults to `/tmp`. |
| `defaults.mysql` | Defaults for MySQL items, including `dbUser`, `dbPassword`, `container`, and `mysqldump`; shared backup settings can also be overridden here. `mysqldump` defaults to `/usr/bin/mysqldump`. |
| `defaults.files` | Defaults for file items, including `tar`; shared backup settings can also be overridden here. `tar` defaults to `/usr/bin/tar`. |
| `mysql` | Mapping of item keys to database settings. An item can set `name`, `dbName`, `backupsPath`, `daysToKeep`, `numberOfFilesToKeep`, `keepChangedFilesOnly`, `hashCachePath`, `compress`, `gzip`, `dbUser`, `dbPassword`, `container`, and `mysqldump`. The item key is the default `name`, and `dbName` defaults to `name`. |
| `files` | Mapping of item keys to either a source path string or a settings mapping. A mapping can set `name`, `path`, `backupsPath`, `daysToKeep`, `numberOfFilesToKeep`, `keepChangedFilesOnly`, `hashCachePath`, `compress`, `gzip`, and `tar`. The item key is the default `name`; `path` must be set for mapping-form items. Existing source paths are resolved from the process working directory and archived; missing paths are skipped. Relative backup destinations are resolved before the archive command changes directory. |
| `gzip` | Defaults to `/usr/bin/gzip`; used when compression is enabled. It can be set in shared defaults or overridden for an item. |

Names used to create backup files must be non-empty and cannot contain whitespace, `/`, NUL, `.` or `..`; other valid Unix filename characters are allowed. `daysToKeep` and `numberOfFilesToKeep` must each be `-1` or a positive integer; `0` is rejected to prevent deleting the backup just generated. `hashCachePath` must be a non-empty path without NUL. Paths, database values, and executable paths are shell-quoted, so spaces and shell-special characters in those values are supported; NUL is not allowed. The `tar`, `gzip`, and `mysqldump` settings must each be a path to a single executable, not a command line with extra arguments. A Docker `container` must be a valid container name or ID. Cleanup treats the item name as a literal filename prefix.

Before starting any backup, the tool checks the fully resolved configuration. Malformed YAML, defaults, or top-level sections are fatal and abort the run. Invalid individual items are reported as `SKIPPED` with their reasons; other valid items continue to run, but the overall process exits with a nonzero status if an item is skipped or fails. Preflight checks required item settings, source readability, backup-directory writability/searchability, and the host executables needed by each item. For container-based MySQL backups it checks host Docker but does not check the in-container `mysqldump`, container state, database credentials, or available disk space. These checks also run in `--dry-run`; runtime conditions may still change after preflight.
