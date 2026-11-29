# backup-tool

`backup-tool` is a PHP command-line utility that creates timestamped backups of MySQL databases and files, and optionally removes old backup archives. It is intended to be run as root from a YAML configuration file.

## Requirements

- PHP 8.3 or later with the YAML (`ext-yaml`) and POSIX (`ext-posix`) extensions.
- Root privileges: the tool will not run as a non-root user.
- The system utilities `mysqldump`, `tar`, `gzip`, and `find`. Their default paths are `/usr/bin/mysqldump`, `/usr/bin/tar`, `/usr/bin/gzip`, and `/usr/bin/find`; they can be overridden in the configuration. Docker is needed when a database entry specifies a container.
- Existing directories for both MySQL and file backups. The tool does not create these directories.

## Usage

Pass the YAML configuration file as the positional argument:

```sh
sudo ./backup-tool /etc/backup-tool.yml
```

Available options:

- `--dry-run` prints the commands that would be run without executing them. Configuration is still loaded and checked.
- `--silent` suppresses progress output and redirects command stderr to `/dev/null`.
- `--version` prints the version and exits.

For example, preview a backup run with:

```sh
sudo ./backup-tool --dry-run /etc/backup-tool.yml
```

Each archive name includes the run start time in `YYYY-MM-DD-HHMMSS` form. MySQL backups are written as `<database>-<timestamp>.sql.gz`; file backups are written as `<name>-<timestamp>.tar.gz`.

If `daysToKeep` is greater than zero, the tool recursively deletes matching `*.sql.gz` and `*.tar.gz` files in the respective backup directories once they are older than that many days. Use dedicated backup directories: cleanup is based on archive extension, not on the names listed in the configuration.

## Configuration

The configuration is a YAML mapping. Both backup directory settings are required, must already exist, and must be directories. The `mysql` and `files` sections are mappings whose keys become archive-name components.

```yaml
title: Nightly backups
mysqlBackupDir: /var/backups/mysql
filesBackupDir: /var/backups/files
daysToKeep: 30

mysql:
  appdb:
    container: mariadb
    mysqldump: /usr/local/bin/mysqldump
  reporting: 

files:
  system-config: /etc
  application: /srv/myapp

# Optional command-path overrides; these are the defaults.
mysqldump: /usr/bin/mysqldump
tar: /usr/bin/tar
gzip: /usr/bin/gzip
find: /usr/bin/find
```

This configuration generates files `appdb-<date>.sql.gz` and `reporting-<date>.sql.gz` under `/var/backups/mysql`, and files `system-config-<date>.tar.gz` and `application-<date>.tar.gz` under `/var/backups/files`. Files older than 30 days will be cleaned up.

Configuration keys are interpreted as follows:

| Key | Meaning |
| --- | --- |
| `title` | Heading printed at the start of a non-silent run. Defaults to `Backup Tool`. |
| `mysqlBackupDir` | Existing destination directory for compressed MySQL dumps. Required even if `mysql` is empty. |
| `filesBackupDir` | Existing destination directory for file archives. Required even if `files` is empty. |
| `daysToKeep` | When greater than zero, cleanup removes matching archives older than this many days. Defaults to `-1`, which disables cleanup. |
| `mysql` | Mapping of database name to optional per-database settings. Each entry can contain `container` and `mysqldump`; the latter overrides the global executable path. |
| `files` | Mapping of archive name to a filesystem path. Existing paths are archived from the filesystem root; missing paths are skipped. Use absolute paths because relative paths may not be resolved as intended. |
| `mysqldump`, `tar`, `gzip`, `find` | Optional global executable-path overrides. |

The `mysqlDumpOptions` setting (and the per-database `mySqlDumpOptions` setting) is currently read but not included in the generated dump command, so it has no effect. Configuration values are interpolated into shell commands without escaping; use trusted values and avoid shell-special characters. Also, external command failures are not reliably reflected in the tool's exit status.
