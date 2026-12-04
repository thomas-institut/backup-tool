# backup-tool

`backup-tool` is a PHP command-line utility that creates timestamped backups of MySQL databases and files, and optionally removes old backup archives. Jobs are configured in a YAML file.

## Requirements

- PHP 8.3 or later with the YAML (`ext-yaml`) extension and `proc_open()` available. 
- An executable Bash at `/bin/bash`.
- File backups need `tar`; compressed backups need `gzip`. MySQL backups use host `mysqldump` unless a container is configured, in which case the tool uses host `docker` (found on `PATH`) to run `mysqldump` inside the container.
- The account running the tool needs access to the configured sources, destinations, and any services the job uses. Backup destinations and any hash-cache directory used for `keepChangedFilesOnly` must already exist and be writable and searchable. The tool does not create them.

## Usage

Pass the YAML configuration file as the positional argument:

```sh
./backup-tool /etc/backup-tool.yml
```

Available options:

- `--dry-run` prints the backup commands without executing them. Configuration and preflight checks still run. **Treat MySQL dry-run output as sensitive:** the printed command includes the configured password, if set.
- `--clean-only` applies the configured retention rules to existing backups without creating new ones. The same configuration and preflight checks run as for a normal backup. Combine with `--dry-run` to preview cleanup without deleting files.
- `--silent` suppresses progress output and successful command stderr, but not configuration warnings or dry-run output. Errors are still reported on stderr.
- `--version` prints the version and exits.

For example, preview a backup run with:

```sh
./backup-tool --dry-run /etc/backup-tool.yml
```

Each backup name includes the run start time in `YYYY-MM-DD-HHMMSS` form. MySQL backups are named `<name>-<timestamp>.sql.gz` when compressed and `<name>-<timestamp>.sql` otherwise. File archives are named `<name>-<timestamp>.tar.gz` when compressed and `<name>-<timestamp>.tar` otherwise.

After generating a backup, a cleanup procedure takes place. Cleanup recursively checks regular files in an item's backup directory whose names begin with its `name` (a literal prefix, not an archive-extension match). Recognized hash-cache files are excluded. When `daysToKeep` is enabled, files more than the configured number of complete 24-hour periods old are selected first. If `keepChangedFilesOnly` is enabled, the remaining files are sorted newest first and each is compared with the next older file; when adjacent contents match, the newer file is selected for deletion. File sizes are compared first, and equal-sized files are compared by SHA-256. Hashes are cached under `hashCachePath` (default `/tmp`) in `.backup-tool.hash.*` files keyed by file path, name, modification time, and size; the corresponding cache is removed when a backup is deleted. Finally, when `numberOfFilesToKeep` is enabled, only the newest remaining files by modification time are kept up to that maximum. Either numeric setting can be `-1` to disable that criterion; both default to `-1`. Neither numeric setting may be `0`, and `keepChangedFilesOnly` defaults to `false`. In other words, by default, no files are deleted. Cleanup does not follow or delete backup symlinks or remove directories. Successful deletion output includes its reason. `--dry-run` lists paths and reasons for existing files only: it creates no new archive, deletes no backups, and writes no hash-cache files.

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
| `mysql` | Mapping of item keys to database settings. An item can set `name`, `dbName`, `backupsPath`, `daysToKeep`, `numberOfFilesToKeep`, `keepChangedFilesOnly`, `hashCachePath`, `compress`, `gzip`, `dbUser`, `dbPassword`, `container`, and `mysqldump`. The item key is the default `name`, and `dbName` defaults to `name`. `dbUser` is required, either on the item or in `defaults.mysql`; `dbPassword` is optional. Setting `container: null` on an item clears an inherited container and runs `mysqldump` on the host. |
| `files` | Mapping of item keys to either a source path string or a settings mapping. A mapping can set `name`, `path`, `backupsPath`, `daysToKeep`, `numberOfFilesToKeep`, `keepChangedFilesOnly`, `hashCachePath`, `compress`, `gzip`, and `tar`. The item key is the default `name`; `path` must be set for mapping-form items. Existing source paths are resolved from the process working directory and archived; missing paths are skipped. Relative backup destinations are resolved before the archive command changes directory. |
|

Names used to create backup files must be non-empty and cannot contain whitespace, `/`, or control characters (including NUL). Dots are allowed, but the exact names `.` and `..` are not. `daysToKeep` and `numberOfFilesToKeep` must each be `-1` or a positive integer; `0` is rejected to prevent deleting the backup just generated. `hashCachePath` must be a non-empty path without NUL. Paths, database values, and executable paths are shell-quoted, so spaces and shell-special characters in those values are supported; NUL is not allowed. The host executable settings `tar`, `gzip`, and `mysqldump` accept a path or a bare executable name looked up on `PATH`, not a command line with extra arguments. A Docker `container` must be a valid container name or ID. Cleanup treats the item name as a literal filename prefix.

Before starting any backup, the tool checks the fully resolved configuration. Malformed YAML, defaults, or top-level sections are fatal and abort the run. Invalid individual items are reported as `SKIPPED` with their reasons; other valid items continue to run, but the overall process exits with a nonzero status if an item is skipped or fails. Preflight checks required item settings, source readability, directory access, and the host executables needed by each item. The backup directory and, when `keepChangedFilesOnly` is enabled, the hash-cache directory must both be writable and searchable, even in `--dry-run`. For container-based MySQL backups it checks host Docker but does not check the in-container `mysqldump`, container state, database credentials, or available disk space. All preflight checks also run in `--dry-run`; runtime conditions may still change after preflight.
