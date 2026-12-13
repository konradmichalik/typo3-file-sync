# Usage

Tasks for turning File Sync on for a storage and keeping it working after a database sync.

## Enable File Sync for a storage

1. Open the **List** module and edit the **File Storage** record.
1. Enable **File Sync** and add the resource handlers under **Resources**.

Missing files of that storage are now fetched or replaced the moment they are requested. The **File Sync** fields appear only on storages with the `Local` driver. To configure a storage in PHP instead, see [`storages`](configuration.md#storages).

## Enable deferred image loading

1. Turn on the feature toggle by hand in `config/system/additional.php` or `settings.php`, since the Install Tool only surfaces core feature toggles:

    ```php
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['fileSync.deferredLoading'] = true;
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['fileSync.previewImages'] = true; // optional, requires deferredLoading
    ```

1. Configure a non-deferrable fallback handler, such as `placeholder_image`, next to `remote_instance`. Without it the render has nothing left to answer with and produces no file at all rather than a placeholder.
1. Set **Defer remote fetching in the frontend (experimental)** (`tx_typo3_file_sync_deferred`) on the **File Storage** record. It only appears in TCA once the toggle is on. A storage configured entirely through PHP lists its UID in [`deferredStorages`](configuration.md#deferredstorages) instead, which also survives a database sync where the checkbox does not.

Images on that storage now render with a placeholder, and the real file is swapped in once the page has loaded. The toggle and either the checkbox or the `deferredStorages` entry are required, not both. How the stages work: [Background](background.md#how-deferred-image-loading-works).

> [!WARNING]
> This feature is experimental. The JSON contract of the materialize endpoint and the `data-file-sync` attribute name may change without a major release.

## Clean up after a database sync

After a database sync from production, `tx_typo3_file_sync_identifier` is empty again while the provisional files still sit on disk. They then count as real and are never replaced. This is the existing behaviour for placeholders, and the remedy belongs in the sync routine:

1. Delete the placeholders and reset the missing-file flags:

    ```bash
    vendor/bin/typo3 file-sync:delete --identifier=placeholder_image
    vendor/bin/typo3 file-sync:reset
    ```

1. Delete `var/file-sync/previews/` if the directory matters to you. The sync replaced `sys_file_processedfile`, so previews stored under the replaced renditions' identifiers are orphaned. Nothing prunes them, and nothing reads them either.

The next request for each of these files goes through the configured handlers again.

> [!NOTE]
> The sync also resets the **Defer remote fetching in the frontend (experimental)** checkbox to off, because production does not carry it. List the storage in [`deferredStorages`](configuration.md#deferredstorages) to keep deferred loading on.
