# Background

How deferred image loading works, where its preview images come from, and where it stops.

## How deferred image loading works

A placeholder for an image on a storage with deferred loading enabled renders immediately, skipping every network-bound resource handler. The browser fetches the real file once the page has loaded, and a small script swaps it in with a crossfade.

![Placeholder, blurred preview and real image swapping in with a crossfade](images/deferred-image-loading.gif)

With [preview images](#preview-images) enabled as well, the same image passes three stages:

| Stage | The visitor sees | Comes from |
| --- | --- | --- |
| 1 | The grey placeholder | The page render |
| 2 | A blurred preview of the rendition, a couple of hundred bytes | Built locally from another rendition |
| 3 | The original | The remote instance |

While an image is pending, the module pulses its brightness gently, so a visitor can tell something is still on its way without any layout changing. The pulse and the crossfade both run only under `prefers-reduced-motion: no-preference`. If the last stage does not deliver a file, the pulse stops and the tag gains `data-file-sync-failed`, a hook a site can style; nothing in this extension reads it back.

### Content security policy

The swap is injected as an external `<script type="module">` tag that carries no nonce. TYPO3's own default frontend content security policy restricts `script-src` to a nonce proxy, so enabling `fileSync.deferredLoading` also registers a `Configuration/ContentSecurityPolicies.php` mutation extending `script-src` with `'self'`, scoped to the frontend.

The mutation is host-agnostic by design. A path scoped to the script's own public URL is not an option: CSP host-source grammar requires a host part, and that URL differs per installation (classic vs Composer) and carries a content hash under Composer mode.

A site with a custom, stricter policy that removes `'self'` again after this mutation runs still blocks the swap.

## Preview images

A preview is a WebP of 32 pixels on its longest edge, blurred twice. It weighs a couple of hundred bytes, so roughly 300 characters once it is base64-encoded into the HTML. [`fileSync.previewImages`](configuration.md#filesyncpreviewimages) does nothing without `fileSync.deferredLoading`: no image is marked, so nothing ever asks for a preview.

A GD build without WebP support produces no previews at all and leaves the grey placeholder in place. The stage answers before it fetches, so nothing is downloaded from the remote instance either.

### Where the source comes from

A preview is built from another rendition of the same original recorded in `sys_file_processedfile`, fetched from the remote instance and blurred locally with GD. That is where the traffic goes, not into the previews themselves.

| Recorded renditions | Source of the preview | Cost |
| --- | --- | --- |
| A backend thumbnail exists | The backend thumbnail | A few kilobytes, against an original in the megabytes |
| No backend thumbnail | The narrowest recorded rendition | Can be a full-size one: the preview then costs as much to fetch as that rendition, for the same couple of hundred bytes of blur |
| The narrowest is the rendition the browser is waiting for | None, no preview is built | Blurring it would download the very file the third stage is about to deliver |

Nothing has to be installed or configured on the remote instance. The renditions are fetched through the same `remote_instance` handler as the originals, so the remote `_processed_` folder only has to be publicly served.

### One preview per rendition

The crop follows the aspect ratio of the rendition the browser is waiting for, so a square slot is not filled with a stretched landscape blur. That means one preview per rendition, not per picture: three renditions of one picture are three previews, each fetching its source once over the lifetime of the store. Within a single page view that download is shared, so all renditions of one picture fetch their source once per batch.

A responsive `srcset` is the one exception: since its candidates typically share one crop, the whole tag shares a single preview. It is built from `src`'s own rendition where `src` is itself pending, otherwise from the first pending candidate in `srcset`. A `<picture>` gets no preview at all, see [Known limitations](#known-limitations).

### Inlined previews

Where a preview is already stored and the tag states its own size, it is inlined as a `data:` URI instead of being requested: into `src` for a plain `<img>`, or as the sole candidate of `srcset` where one is present, since `srcset`, once there, is all the browser ever reads. TYPO3's default frontend content security policy permits `data:` in `img-src`, so only a hand-written policy dropping `data:` blocks it. This is a different question from the `script-src` one above, which is about the injected module not running in the first place.

### Where previews are stored

Previews live in `var/file-sync/previews/`, outside the database and outside the file storage. A database sync from production does not touch them, and neither do `file-sync:delete` and `file-sync:reset`.

A sync does replace `sys_file_processedfile`, and previews are keyed by the processed identifier, so the previews of the renditions it replaced become orphans that nothing prunes. Deleting the directory costs nothing but a repeat of the preview stage, since every preview is rebuilt the next time a page holding that image is visited. See [Clean up after a database sync](usage.md#clean-up-after-a-database-sync).

### An image that stays blurred

An image that stays blurred is a failure rather than a slow success: the preview arrived and the original never did. The module writes a warning to the browser console when the materialize endpoint answers with an error status, so that case is visible. The commoner one is not: a `200` carrying `unavailable` for a single image is indistinguishable from a working response and is logged nowhere.

A report about one blurred image among many therefore has to start with `var/log/typo3_file_sync.log`. Either way the tag stops shimmering and gains `data-file-sync-failed` once the last stage has run, so a visitor sees a static image rather than one that keeps animating toward a result that already failed.

## Known limitations

- **`srcset` and `<source>` swap per candidate.** A `srcset` on an `<img>`, and every `<source>` inside a `<picture>`, swaps candidate by candidate, each with its own token, independently of `src` and of each other. A `srcset` the strict candidate parser cannot confidently read (an unescaped comma inside a filename, a `data:` URI among the candidates), or one naming more candidates than one materialize batch could carry, takes the whole tag down with it: the tag is left exactly as it was rather than half-marked for a swap the browser would never read.
- **No preview inside `<picture>`.** A `<picture>`'s own `<img>` and every `<source>` inside it take no part in the preview stage. The browser renders whichever source matches or, failing all of them, the img, never more than one, so a preview built for a crop the visitor might never see would be wasted.
- **50 images per page view.** At most 50 images are materialized per page view, in document order with the visible ones first. There is no second pass on scroll, so anything past that limit stays a placeholder until the page is reloaded.
- **A fallback handler is required.** A storage with deferred loading enabled needs a non-deferrable fallback handler, such as the placeholder image generator, configured alongside the remote one. Without it the render has nothing left to answer with and produces no file at all rather than a placeholder.
- **`script-src 'self'` for the whole frontend.** Enabling `fileSync.deferredLoading` widens `script-src` to `'self'` for the whole frontend, not only for the swap module's own URL, since a CSP source expression cannot be scoped to a path without a host. Any other same-origin script becomes loadable under `script-src` as a side effect, on any site that otherwise relies on the nonce proxy to keep it to nonce-tagged scripts only.
- **Caches that strip query strings.** A provisional `<img>`'s `src` carries a query suffix, so a browser that already cached the placeholder does not go on serving it once the real file has replaced it on disk under the same path, which TYPO3's own default `.htaccess` caches for a month. A CDN or reverse proxy that strips or normalizes query strings on static assets defeats this, so materialized images stay stuck at whatever it last cached until that layer's own cache expires.
- **Rate limit of the materialize endpoint.** The endpoint is public and unauthenticated, so it is rate limited to 60 requests per minute per client address and 600 per minute for the site as a whole, answering `429` beyond either. A page view costs at most two requests, one per stage.
- **The per-address limit trusts the address.** With `$GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyHeaderMultiValue']` set to `first` and `reverseProxyIP` matching your proxy, TYPO3 reads the client address from the first `X-Forwarded-For` entry, which the client writes. The site-wide limit is what still holds there.
- **No preview without `width` and `height`.** An image whose markup states no `width` and `height` gets no preview and keeps the grey placeholder until the original arrives. A preview is 32 pixels on its longest edge, so a tag laid out from whatever its `src` turns out to be would collapse and grow back again: two layout shifts where the placeholder alone costs none. TYPO3's own image rendering (`f:image`, `f:media`, the `IMAGE` cObj) always writes both attributes, so this concerns hand-written markup only.
- **No preview without recorded dimensions.** A rendition whose `sys_file_processedfile` row records no dimensions, and whose original has no sibling rendition that does, keeps the grey placeholder; so does a row whose `identifier` is still empty, and a picture whose only recorded rendition is the one being waited for. Nothing is ever stored in these cases, so the image is marked again on every response and costs one preview request per page view for as long as that stays true. This is a steady state, not a failure.
