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

namespace KonradMichalik\Typo3FileSync\Tests\Functional;

use TYPO3\CMS\Core\Http\{NormalizedParams, ServerRequest};

/**
 * SiteRequest.
 *
 * TYPO3 derives the site path from the entry script, which is meaningless
 * under PHPUnit. An index.php below $sitePath is what a real installation at
 * that path looks like.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class SiteRequest
{
    /**
     * @param array<string, string> $extra
     *
     * @return array<string, string>
     */
    public static function serverParams(string $sitePath, array $extra = []): array
    {
        return $extra + [
            'HTTP_HOST' => 'example.com',
            'SCRIPT_NAME' => $sitePath.'index.php',
            'REQUEST_URI' => $sitePath,
        ];
    }

    public static function withNormalizedParams(ServerRequest $request): ServerRequest
    {
        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }
}
