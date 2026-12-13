# Reference

The console commands of File Sync, called through `vendor/bin/typo3`.

## Console commands

| Command | Purpose |
| --- | --- |
| [`file-sync:fetch`](#file-syncfetch) | Fetch missing files in bulk |
| [`file-sync:reset`](#file-syncreset) | Reset the missing-file flags |
| [`file-sync:delete`](#file-syncdelete) | Delete files fetched by File Sync |

### `file-sync:fetch`

Fetches every file of the enabled storages that has a `sys_file` record but is missing on disk, instead of waiting for a page to request it. Use it to warm up a staging or local system, to prepare a deterministic state before a test run, or to pull in one folder you are working on.

```bash
vendor/bin/typo3 file-sync:fetch [--storage=<uid>] [--path=<prefix>] [--identifier=<handler>]... [--limit=<count>] [--pause=<ms>] [--dry-run]
```

| Option | Default | Effect |
| --- | --- | --- |
| `--storage`, `-s` | all enabled storages | Only this storage |
| `--path`, `-p` | `/` | Only files whose identifier starts with this string. Add a trailing slash to match a folder: `/user_upload` also matches `/user_upload_old/` |
| `--identifier`, `-i` | every handler except placeholder handlers | Only these resource handlers, can be repeated |
| `--limit`, `-l` | `0`, no limit | Fetch at most this many files |
| `--pause` | `0` | Milliseconds to wait between two batches of 50 files |
| `--dry-run` | | Report the number and size of the missing files without fetching them |

```bash
vendor/bin/typo3 file-sync:fetch --dry-run
vendor/bin/typo3 file-sync:fetch
vendor/bin/typo3 file-sync:fetch --storage=1 --path=/user_upload/courses/
vendor/bin/typo3 file-sync:fetch --limit=500 --pause=1000
```

- **Placeholders:** without `--identifier`, a file the remote cannot deliver is reported as unavailable instead of being replaced by a placeholder. Pass `--identifier=placeholder_image` to generate placeholders on purpose.
- **Exit code:** non-zero when a file failed with an error. Unavailable files do not count as errors. Run with `-v` to list every unavailable or failed file.
- **Interrupted runs:** start it again, files already on disk are skipped.
- **`--limit` is not paging:** files the remote cannot deliver stay missing and are counted again by the next run, so repeated runs with the same limit can get stuck on them. Use `--path` to split a large storage instead.
- **Processed files** are not fetched. They are still rendered on demand.

> [!NOTE]
> The command downloads files from the remote instance without pausing, each batch of 50 in parallel. Lower the load with the [`concurrency`](configuration.md#concurrency) option of the Remote Instance handler and with `--pause`.

### `file-sync:reset`

Resets the `missing` flag on `sys_file` records of all enabled storages or of one storage.

```bash
vendor/bin/typo3 file-sync:reset [--storage=<uid>]
```

| Option | Default | Effect |
| --- | --- | --- |
| `--storage`, `-s` | all enabled storages | Only this storage |

```bash
vendor/bin/typo3 file-sync:reset --storage=1
```

### `file-sync:delete`

Removes files previously fetched by File Sync, filtered by handler or storage. One of `--identifier` or `--all` is required; with neither, the command stops with an error. `--all` overrides `--identifier`.

```bash
vendor/bin/typo3 file-sync:delete (--identifier=<handler>... | --all) [--storage=<uid>]
```

| Option | Default | Effect |
| --- | --- | --- |
| `--identifier`, `-i` | | Only files fetched by these resource handlers, can be repeated |
| `--all`, `-a` | | Files fetched by any handler |
| `--storage`, `-s` | all enabled storages | Only this storage |

```bash
vendor/bin/typo3 file-sync:delete --all
vendor/bin/typo3 file-sync:delete --identifier=remote_instance
vendor/bin/typo3 file-sync:delete --identifier=remote_instance --storage=1
```

> [!WARNING]
> `file-sync:delete --all` permanently removes all files that were fetched by any handler. Run `file-sync:reset` afterwards to allow them to be re-synced on next access.
