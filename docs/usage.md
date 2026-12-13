# Usage

Back to [documentation overview](README.md).

## Backend

1. Go to the **List** module and edit a **File Storage** record
2. Enable **File Sync** and configure the resource handlers

## Enabling it

Enable it by hand in `config/system/additional.php` (or `settings.php`), since the Install Tool only surfaces core feature toggles:

```php
$GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['fileSync.deferredLoading'] = true;
$GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['fileSync.previewImages'] = true; // optional, requires deferredLoading
```

A per-storage checkbox, **Defer remote fetching in the frontend (experimental)** (`tx_typo3_file_sync_deferred`), then needs to be set on the **File Storage** record; it only appears in TCA once the toggle above is on. The toggle and either the checkbox or a UID in `deferredStorages` are required, not both: a storage provisioned entirely through PHP (see [Configuration](configuration.md)) can set this without the checkbox, and `deferredStorages` survives a database sync where the checkbox would not:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['typo3_file_sync']['deferredStorages'][] = 1;
```

A storage with deferred loading enabled needs a non-deferrable fallback handler, such as the placeholder image generator, configured alongside the remote one. Without it the render has nothing left to answer with and produces no file at all rather than a placeholder.

> [!WARNING]
> This feature is experimental. The JSON contract of the materialize endpoint and the `data-file-sync` attribute name may change without a major release.

## After a database sync

After a database sync from production, `tx_typo3_file_sync_identifier` is empty again while the provisional files still sit on disk. They then count as real and are never replaced. This is the existing behaviour for placeholders, and the remedy belongs in the sync routine:

```bash
vendor/bin/typo3 file-sync:delete --identifier=placeholder_image
vendor/bin/typo3 file-sync:reset
```

A sync also replaces `sys_file_processedfile`, so previews stored under the replaced renditions' identifiers are orphaned. Nothing prunes them, and nothing reads them either. Deleting `var/file-sync/previews/` belongs in the same routine if the directory matters to you.
