# Extending

Custom resource handlers add another source for missing files, next to the built-in [`remote_instance` and `placeholder_image`](configuration.md#resource-handlers).

## Add a custom resource handler

1. Implement `RemoteResourceInterface`:

    ```php
    namespace Acme\CourseAssets\Resource\Handler;

    use KonradMichalik\Typo3FileSync\Resource\RemoteResourceInterface;
    use TYPO3\CMS\Core\Resource\FileInterface;

    final class AssetArchiveResource implements RemoteResourceInterface
    {
        public function __construct(array|string|null $configuration) {}

        public function getFile(string $fileIdentifier, string $filePath, ?FileInterface $fileObject = null): mixed
        {
            // Return the file content as a string or stream resource,
            // or false if this handler cannot provide the file
        }
    }
    ```

1. Register it in your `ext_localconf.php`:

    ```php
    $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['typo3_file_sync']['resourceHandler']['asset_archive'] = [
        'title' => 'LLL:EXT:course_assets/Resources/Private/Language/locallang.xlf:asset_archive',
        'config' => [
            'label' => 'LLL:EXT:course_assets/Resources/Private/Language/locallang.xlf:asset_archive.config',
            'config' => [
                'type' => 'input',
            ],
        ],
        'handler' => \Acme\CourseAssets\Resource\Handler\AssetArchiveResource::class,
    ];
    ```

The handler can now be chained under the identifier `asset_archive` in [`storages`](configuration.md#storages). Implementing `DeferrableResourceInterface` outside this extension is not supported.

## Prefetch several files at once

A handler that can fetch several files at once may additionally implement `BatchRemoteResourceInterface`, so File Sync prefetches them concurrently ahead of the serial calls FAL makes one file at a time:

```php
use KonradMichalik\Typo3FileSync\Resource\BatchRemoteResourceInterface;
use KonradMichalik\Typo3FileSync\Resource\RemoteResourceInterface;

final class AssetArchiveResource implements RemoteResourceInterface, BatchRemoteResourceInterface
{
    // __construct() and getFile() as above

    /**
     * @param list<string> $filePaths
     */
    public function prefetch(array $filePaths): void
    {
        // Download $filePaths concurrently and cache them for the getFile() calls that follow
    }
}
```

## Mark a handler that generates stand-ins

A handler that generates a stand-in instead of delivering the real file implements the marker interface `KonradMichalik\Typo3FileSync\Resource\GeneratingResourceInterface`, like the built-in Placeholder Image handler. [`file-sync:fetch`](reference.md#file-syncfetch) skips such handlers unless they are named with `--identifier`.
