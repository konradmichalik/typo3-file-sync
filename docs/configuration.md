# Configuration

File Sync is configured per storage, either on the **File Storage** record in the backend or in PHP (`ext_localconf.php` or `config/system/additional.php`), plus two feature toggles.

| Setting | Type | Default | Effect |
| --- | --- | --- | --- |
| [`storages`](#storages) | array, keyed by storage UID | none | Resource handlers of a storage, tried in order |
| [`deferredStorages`](#deferredstorages) | list of storage UIDs | `[]` | Deferred loading for these storages, regardless of their checkbox |
| [`fileSync.deferredLoading`](#filesyncdeferredloading) | feature toggle, bool | `false` | Enables deferred image loading |
| [`fileSync.previewImages`](#filesyncpreviewimages) | feature toggle, bool | `false` | Adds the blurred preview stage to deferred loading |

## `storages`

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['typo3_file_sync']['storages'][1] = [
    [
        'identifier' => 'remote_instance',
        'configuration' => 'https://production.example.com',
    ],
    [
        'identifier' => 'placeholder_image',
        'configuration' => '#CCCCCC, #969696',
    ],
];
```

The array key (`1`) is the UID of the file storage. Handlers are tried in the order listed, so this chain fetches real assets when available and falls back to a placeholder when they are not. The handlers and their options are listed under [Resource handlers](#resource-handlers), the backend alternative under [Enable File Sync for a storage](usage.md#enable-file-sync-for-a-storage).

## `deferredStorages`

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['typo3_file_sync']['deferredStorages'][] = 1;
```

A storage UID listed here is deferred regardless of its own **Defer remote fetching in the frontend (experimental)** checkbox. That checkbox lives on the storage record, so a database sync from production, which does not carry it, resets it back to off. A storage configured entirely through PHP needs this override, otherwise every sync silently turns deferred loading back off.

It still requires [`fileSync.deferredLoading`](#filesyncdeferredloading) and a non-deferrable fallback handler, see [Enable deferred image loading](usage.md#enable-deferred-image-loading).

## `fileSync.deferredLoading`

```php
$GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['fileSync.deferredLoading'] = true;
```

Set it by hand in `config/system/additional.php` or `settings.php`, since the Install Tool only surfaces core feature toggles. It also extends the frontend `script-src` with `'self'`, see [Known limitations](background.md#known-limitations).

## `fileSync.previewImages`

```php
$GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['fileSync.previewImages'] = true;
```

It requires `fileSync.deferredLoading` and does nothing without it. Set on its own it is simply inert, and nothing warns about it. Previews need a GD build with WebP support, see [Preview images](background.md#preview-images).

## Resource handlers

File Sync ships two built-in resource handlers. Chain them in [`storages`](#storages) to try them in order; the first one that answers wins.

| Handler | Identifier | Configuration |
| --- | --- | --- |
| [Remote Instance](#remote_instance) | `remote_instance` | Base URL as string, or an array with `url`, `connect_timeout`, `timeout`, `concurrency` |
| [Placeholder Image](#placeholder_image) | `placeholder_image` | `'<background>, <text>'` as string, or an array with `backgroundColor`, `textColor` |

### `remote_instance`

Fetches missing files from a remote TYPO3 instance via HTTP(S). The file path is appended to the base URL and requested with a `GET`; any non-`200` response is treated as "not available", so the next handler in the chain can take over.

The array form, and with it `connect_timeout`, `timeout` and `concurrency`, is only available in PHP [`storages`](#storages). The backend field takes the URL string only, and a storage enabled on its record ignores its `storages` entry.

```php
'identifier' => 'remote_instance',
'configuration' => [
    'url' => 'https://production.example.com',
    'connect_timeout' => 5,
    'timeout' => 15,
    'concurrency' => 8,
],
```

| Option | Type | Default | Effect |
| --- | --- | --- | --- |
| [`url`](#url) | string | none | Base URL of the remote instance |
| [`connect_timeout`](#connect_timeout) | int, seconds | `5` | Connect timeout |
| [`timeout`](#timeout) | int, seconds | `15` | Request timeout |
| [`concurrency`](#concurrency) | int | `8` | Files downloaded in parallel |

#### `url`

```php
'configuration' => 'https://production.example.com',
```

A plain string is the same as `['url' => '…']`. If the remote instance is protected by `.htaccess` or similar, include the credentials in the URL, or use `%env()%` placeholders, which work in both backend and PHP configuration:

```text
https://user:password@production.example.com
https://%env(REMOTE_USER)%:%env(REMOTE_PASS)%@production.example.com
```

> [!WARNING]
> `%env()%` placeholders resolve **any** environment variable of the process. Since File Sync is configured on `sys_file_storage` records, anyone able to edit a file storage can read arbitrary environment values (e.g. database credentials) by sending them to a remote host. Editing file storages is an admin-level task: keep it restricted to trusted backend administrators.

#### `connect_timeout`

```php
'connect_timeout' => 5,
```

Seconds to wait for the connection, so an unreachable remote instance cannot block page rendering indefinitely.

#### `timeout`

```php
'timeout' => 15,
```

Seconds to wait for the whole request, so a slow remote instance cannot block page rendering indefinitely.

#### `concurrency`

```php
'concurrency' => 2,
```

When several files are needed at once (deferred image loading, [`file-sync:fetch`](reference.md#file-syncfetch)), the handler downloads up to this many in parallel. Lower it to reduce the load on the remote instance.

### `placeholder_image`

Generates local placeholder images that show the original file dimensions as a text overlay (e.g. `1920 x 1080`). Supports `jpg`/`jpeg`, `png`, `gif`, `webp` and `avif` through GD, where `avif` falls back to PNG without GD AVIF support, plus `svg`.

```php
'identifier' => 'placeholder_image',
'configuration' => '#CCCCCC, #969696', // backgroundColor, textColor
```

| Value | Default | Effect |
| --- | --- | --- |
| First color, or `backgroundColor` | `#CCCCCC` | Background color |
| Second color, or `textColor` | `#969696` | Text color |
