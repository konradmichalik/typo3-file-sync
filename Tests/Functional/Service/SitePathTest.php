<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_file_sync" TYPO3 CMS extension.
 *
 * (c) 2025-2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3FileSync\Tests\Functional\Service;

use KonradMichalik\Typo3FileSync\Service\SitePath;
use KonradMichalik\Typo3FileSync\Tests\Functional\SiteRequest;
use PHPUnit\Framework\Attributes\{CoversClass, Test};
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * SitePathTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
#[CoversClass(SitePath::class)]
final class SitePathTest extends FunctionalTestCase
{
    #[Test]
    public function prefixIsASlashForASiteAtTheDocumentRoot(): void
    {
        self::assertSame('/', SitePath::prefix(self::requestAt('/')));
    }

    #[Test]
    public function prefixIsRootedAndTrailingSlashedForASiteBelowTheDocumentRoot(): void
    {
        self::assertSame('/sub/dir/', SitePath::prefix(self::requestAt('/sub/dir/')));
    }

    /**
     * DeferredImageMiddleware runs ahead of the middleware that adds the
     * attribute, so on a subdirectory install the prefix has to come from the
     * server params there.
     */
    #[Test]
    public function prefixIsDerivedFromTheServerParamsWithoutNormalizedParams(): void
    {
        $request = new ServerRequest('https://example.com/sub/dir/', 'GET', 'php://input', [], SiteRequest::serverParams('/sub/dir/'));

        self::assertSame('/sub/dir/', SitePath::prefix($request));
    }

    #[Test]
    public function absoluteLeavesAUrlWithASchemeUntouched(): void
    {
        self::assertSame(
            'https://cdn.example.com/x.jpg',
            SitePath::absolute('https://cdn.example.com/x.jpg', self::requestAt('/sub/dir/')),
        );
    }

    #[Test]
    public function absoluteLeavesAnAlreadyRootedUrlUntouched(): void
    {
        self::assertSame('/fileadmin/x.jpg', SitePath::absolute('/fileadmin/x.jpg', self::requestAt('/sub/dir/')));
    }

    #[Test]
    public function absoluteRootsARelativeUrlAtTheSite(): void
    {
        self::assertSame('/sub/dir/fileadmin/x.jpg', SitePath::absolute('fileadmin/x.jpg', self::requestAt('/sub/dir/')));
    }

    private static function requestAt(string $sitePath): ServerRequest
    {
        return SiteRequest::withNormalizedParams(
            new ServerRequest('https://example.com'.$sitePath, 'GET', 'php://input', [], SiteRequest::serverParams($sitePath)),
        );
    }
}
