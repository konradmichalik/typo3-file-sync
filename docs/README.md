# Documentation

Documentation for the TYPO3 extension `typo3_file_sync`.

| Topic | What's inside |
|-------|---------------|
| [Usage](usage.md) | Enabling File Sync in the backend, enabling deferred image loading, and the routine after a database sync |
| [Configuration](configuration.md) | Backend UI setup, the full PHP option set, and chaining handlers |
| [Resource handlers](configuration.md#resource-handlers) | The built-in Remote Instance and Placeholder Image handlers, Basic Auth, timeouts, and concurrency |
| [CLI commands](reference.md#console-commands) | Fetching missing files in bulk, resetting missing-file flags and deleting synced files |
| [Deferred image loading](background.md) | The experimental three-stage pipeline, preview image generation internals, known limitations, and database-sync behavior |
| [Custom resource handlers](extending.md) | Implementing `RemoteResourceInterface`, the optional batch-fetch extension point and the generating-handler marker |
