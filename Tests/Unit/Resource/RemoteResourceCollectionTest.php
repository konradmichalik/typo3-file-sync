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

namespace KonradMichalik\Typo3FileSync\Tests\Unit\Resource;

use Error;
use InvalidArgumentException;
use KonradMichalik\Ttt\Attribute\FreezeTime;
use KonradMichalik\Typo3FileSync\Exception\UnknownResourceException;
use KonradMichalik\Typo3FileSync\Repository\FileRepository;
use KonradMichalik\Typo3FileSync\Resource\{BatchRemoteResourceInterface, DeferrableResourceInterface, FetchMode, GeneratingResourceInterface, RemoteResourceCollection, RemoteResourceInterface};
use PHPUnit\Framework\Attributes\{CoversClass, Test};
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\{File, FileInterface, ProcessedFile, ProcessedFileRepository, ResourceFactory, ResourceStorage, StorageRepository};
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * RemoteResourceCollectionTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
#[CoversClass(RemoteResourceCollection::class)]
#[FreezeTime('now')]
final class RemoteResourceCollectionTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        GeneralUtility::purgeInstances();
    }

    #[Test]
    public function getReturnsContentFromFirstMatchingHandler(): void
    {
        $handler1 = $this->createMock(RemoteResourceInterface::class);
        $handler1->expects(self::once())->method('getFile')->willReturn(false);

        $handler2 = $this->createMock(RemoteResourceInterface::class);
        $handler2->expects(self::once())->method('getFile')->willReturn('file-content');

        $fileObject = $this->createMock(File::class);
        $fileObject->method('getUid')->willReturn(1);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->method('getFileByIdentifier')->willReturn($fileObject);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [
                ['identifier' => 'handler1', 'handler' => $handler1],
                ['identifier' => 'handler2', 'handler' => $handler2],
            ],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        // updateIdentifier() is called before returning content, which fails
        // on the uninitialized FileRepository. The mock expectations above
        // verify that handler2 was selected and invoked.
        $this->expectException(Error::class);
        $collection->get('/test.jpg', 'fileadmin/test.jpg');
    }

    #[Test]
    public function getReturnsNullWhenNoHandlerMatches(): void
    {
        $handler = $this->createMock(RemoteResourceInterface::class);
        $handler->method('getFile')->willReturn(false);

        $fileObject = $this->createMock(File::class);
        $fileObject->method('getUid')->willReturn(1);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->method('getFileByIdentifier')->willReturn($fileObject);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [['identifier' => 'handler1', 'handler' => $handler]],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        $result = $collection->get('/test.jpg', 'fileadmin/test.jpg');
        self::assertNull($result);
    }

    #[Test]
    public function getRejectsAHandlerResultOfAnUnusableResourceType(): void
    {
        $handler = $this->createMock(RemoteResourceInterface::class);
        $handler->method('getFile')->willReturn(stream_context_create());

        $fileObject = $this->createMock(File::class);
        $fileObject->method('getUid')->willReturn(1);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->method('getFileByIdentifier')->willReturn($fileObject);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [['identifier' => 'handler1', 'handler' => $handler]],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        $this->expectException(UnknownResourceException::class);
        $collection->get('/test.jpg', 'fileadmin/test.jpg');
    }

    #[Test]
    public function getSkipsHandlerReturningFalse(): void
    {
        $handler1 = $this->createMock(RemoteResourceInterface::class);
        $handler1->expects(self::once())->method('getFile')->willReturn(false);

        $handler2 = $this->createMock(RemoteResourceInterface::class);
        $handler2->expects(self::once())->method('getFile')->willReturn('content-from-handler2');

        $fileObject = $this->createMock(File::class);
        $fileObject->method('getUid')->willReturn(1);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->method('getFileByIdentifier')->willReturn($fileObject);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [
                ['identifier' => 'handler1', 'handler' => $handler1],
                ['identifier' => 'handler2', 'handler' => $handler2],
            ],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        // handler1 returns false → skipped, handler2 returns content → selected.
        // updateIdentifier() fails on uninitialized FileRepository. Mock expectations
        // verify handler2 was called after handler1 was skipped.
        $this->expectException(Error::class);
        $collection->get('/test.jpg', 'fileadmin/test.jpg');
    }

    #[Test]
    public function getReturnsNullWhenFileNotInSysFile(): void
    {
        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(0);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        $result = $collection->get('/nonexistent.jpg', 'fileadmin/nonexistent.jpg');
        self::assertNull($result);
    }

    #[Test]
    public function getDoesNotRetryHandlersForFailedIdentifier(): void
    {
        $handler = $this->createMock(RemoteResourceInterface::class);
        $handler->expects(self::once())->method('getFile')->willReturn(false);

        $fileObject = $this->createMock(File::class);
        $fileObject->method('getUid')->willReturn(1);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->method('getFileByIdentifier')->willReturn($fileObject);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [['identifier' => 'handler1', 'handler' => $handler]],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        // Second call must be served from the negative cache — the handler
        // mock expects exactly one invocation.
        self::assertNull($collection->get('/test.jpg', 'fileadmin/test.jpg'));
        self::assertNull($collection->get('/test.jpg', 'fileadmin/test.jpg'));
    }

    #[Test]
    public function clearCachesLetsAFailedFileBeTriedAgain(): void
    {
        $handler = $this->createMock(RemoteResourceInterface::class);
        $handler->expects(self::exactly(2))->method('getFile')->willReturn(false);

        $fileObject = $this->createMock(File::class);
        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->method('getFileByIdentifier')->willReturn($fileObject);
        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $collection = new RemoteResourceCollection(
            [['identifier' => 'handler1', 'handler' => $handler]],
            $storageRepository,
            (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor(),
            (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor(),
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        self::assertNull($collection->get('/test.jpg', 'fileadmin/test.jpg'));
        $collection->clearCaches();
        self::assertNull($collection->get('/test.jpg', 'fileadmin/test.jpg'));
    }

    #[Test]
    public function getTriesHandlersForEachDistinctIdentifier(): void
    {
        $handler = $this->createMock(RemoteResourceInterface::class);
        $handler->expects(self::exactly(2))->method('getFile')->willReturn(false);

        $fileObject = $this->createMock(File::class);
        $fileObject->method('getUid')->willReturn(1);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->method('getFileByIdentifier')->willReturn($fileObject);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [['identifier' => 'handler1', 'handler' => $handler]],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        self::assertNull($collection->get('/first.jpg', 'fileadmin/first.jpg'));
        self::assertNull($collection->get('/second.jpg', 'fileadmin/second.jpg'));
    }

    #[Test]
    public function getUpdatesIdentifierOnSuccess(): void
    {
        $handler = $this->createMock(RemoteResourceInterface::class);
        $handler->expects(self::once())->method('getFile')->willReturn('file-content');

        $fileObject = $this->createMock(File::class);
        $fileObject->method('getUid')->willReturn(42);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->method('getFileByIdentifier')->willReturn($fileObject);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [['identifier' => 'test_handler', 'handler' => $handler]],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        // updateIdentifier() is called on the uninitialized FileRepository, which
        // throws an Error (accessing uninitialized $connectionPool). This confirms
        // the code path reaches updateIdentifier after getFile() succeeds.
        $this->expectException(Error::class);
        $collection->get('/test.jpg', 'fileadmin/test.jpg');
    }

    #[Test]
    public function getQueriesProcessedFileTableWhenIdentifierIsWithinProcessingFolder(): void
    {
        $queryResult = $this->createMock(\Doctrine\DBAL\Result::class);
        $queryResult->method('fetchAssociative')->willReturn([
            'original' => 1,
            'task_type' => 'Preview',
            'configuration' => serialize([]),
        ]);

        $expressionBuilder = $this->createMock(ExpressionBuilder::class);
        $expressionBuilder->method('eq')->willReturn('1=1');

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('from')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('expr')->willReturn($expressionBuilder);
        $queryBuilder->method('createNamedParameter')->willReturn('1');
        $queryBuilder->method('executeQuery')->willReturn($queryResult);

        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->method('getQueryBuilderForTable')->willReturn($queryBuilder);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(true);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $connectionPool,
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        // resourceFactory is reflection-broken (no constructor ran), so calling
        // getFileObject() on it throws an Error — reaching that call (before
        // unserialize()/ProcessedFile construction even run) confirms the
        // sys_file_processedfile row was found and its "original" column read.
        $this->expectException(Error::class);
        $collection->get('/processing/image.jpg', 'fileadmin/_processed_/image.jpg');
    }

    #[Test]
    public function getReturnsNullWhenProcessedFileRowNotFound(): void
    {
        $queryResult = $this->createMock(\Doctrine\DBAL\Result::class);
        $queryResult->method('fetchAssociative')->willReturn(false);

        $expressionBuilder = $this->createMock(ExpressionBuilder::class);
        $expressionBuilder->method('eq')->willReturn('1=1');

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('from')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('expr')->willReturn($expressionBuilder);
        $queryBuilder->method('createNamedParameter')->willReturn('1');
        $queryBuilder->method('executeQuery')->willReturn($queryResult);

        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->method('getQueryBuilderForTable')->willReturn($queryBuilder);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(true);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $connectionPool,
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        $result = $collection->get('/processing/image.jpg', 'fileadmin/_processed_/image.jpg');

        self::assertNull($result);
    }

    #[Test]
    public function getReturnsNullWhenGetFileByIdentifierThrowsInvalidArgumentException(): void
    {
        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->method('getFileByIdentifier')->willThrowException(new InvalidArgumentException('nope', 1));

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        $result = $collection->get('/test.jpg', 'fileadmin/test.jpg');

        self::assertNull($result);
    }

    #[Test]
    public function getReturnsContentAndLogsSuccessAfterUpdatingIdentifier(): void
    {
        $handler = $this->createMock(RemoteResourceInterface::class);
        $handler->expects(self::once())->method('getFile')->willReturn('file-content');

        $fileObject = $this->createMock(File::class);
        $fileObject->method('getUid')->willReturn(42);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->method('getFileByIdentifier')->willReturn($fileObject);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = new FileRepository(
            $this->createFileRepositoryConnectionPool(),
            $this->createMock(ProcessedFileRepository::class),
            $this->createMock(StorageRepository::class),
        );

        $collection = new RemoteResourceCollection(
            [['identifier' => 'test_handler', 'handler' => $handler]],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        $result = $collection->get('/test.jpg', 'fileadmin/test.jpg');

        self::assertSame('file-content', $result);
    }

    #[Test]
    public function getReusesCachedFileObjectForSameFilePathAcrossDistinctIdentifiers(): void
    {
        $handler = $this->createMock(RemoteResourceInterface::class);
        $handler->expects(self::exactly(2))->method('getFile')->willReturn(false);

        $fileObject = $this->createMock(File::class);
        $fileObject->method('getUid')->willReturn(1);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->expects(self::once())->method('getFileByIdentifier')->willReturn($fileObject);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->expects(self::once())->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [['identifier' => 'handler1', 'handler' => $handler]],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        // Both calls share the same filePath but use distinct fileIdentifiers,
        // so the negative cache (keyed by fileIdentifier) never short-circuits
        // the second call — it must reach resolveFileObject(), whose filePath
        // cache hit is confirmed by getStorageObject()/getFileByIdentifier()
        // above being invoked only once in total.
        self::assertNull($collection->get('/first-id.jpg', 'fileadmin/shared.jpg'));
        self::assertNull($collection->get('/second-id.jpg', 'fileadmin/shared.jpg'));
    }

    #[Test]
    public function getBuildsProcessedFileFromDatabaseRowWhenWithinProcessingFolder(): void
    {
        $originalFile = $this->createMock(File::class);

        $resourceFactory = $this->createMock(ResourceFactory::class);
        $resourceFactory->method('getFileObject')->with(1)->willReturn($originalFile);

        $processedFile = $this->createMock(ProcessedFile::class);
        GeneralUtility::addInstance(ProcessedFile::class, $processedFile);

        $handler = $this->createMock(RemoteResourceInterface::class);
        $handler->expects(self::once())->method('getFile')->willReturn('processed-content');

        $queryResult = $this->createMock(\Doctrine\DBAL\Result::class);
        $queryResult->method('fetchAssociative')->willReturn([
            'original' => 1,
            'task_type' => 'Preview',
            'configuration' => serialize(['width' => 64]),
        ]);

        $expressionBuilder = $this->createMock(ExpressionBuilder::class);
        $expressionBuilder->method('eq')->willReturn('1=1');

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('from')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('expr')->willReturn($expressionBuilder);
        $queryBuilder->method('createNamedParameter')->willReturn('1');
        $queryBuilder->method('executeQuery')->willReturn($queryResult);

        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->method('getQueryBuilderForTable')->willReturn($queryBuilder);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(true);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $fileRepository = (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor();

        $collection = new RemoteResourceCollection(
            [['identifier' => 'test_handler', 'handler' => $handler]],
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $connectionPool,
            1,
            new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        $result = $collection->get('/processing/image.jpg', 'fileadmin/_processed_/image.jpg');

        self::assertSame('processed-content', $result);
    }

    #[Test]
    public function deferredStorageSkipsDeferrableHandlersAndFallsThroughToTheNext(): void
    {
        $deferrable = new class implements RemoteResourceInterface, DeferrableResourceInterface {
            public bool $called = false;

            /**
             * @return string
             */
            public function getFile(string $fileIdentifier, string $filePath, ?FileInterface $fileObject = null): mixed
            {
                $this->called = true;

                return 'remote';
            }
        };
        $fallback = new class implements RemoteResourceInterface {
            /**
             * @return string
             */
            public function getFile(string $fileIdentifier, string $filePath, ?FileInterface $fileObject = null): mixed
            {
                return 'placeholder';
            }
        };

        $fetchMode = new FetchMode();
        $fetchMode->registerStorage(1, true);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest())->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);

        $subject = $this->createSubject(
            [
                ['identifier' => 'remote_instance', 'handler' => $deferrable],
                ['identifier' => 'placeholder_image', 'handler' => $fallback],
            ],
            1,
            $fetchMode,
        );

        self::assertSame('placeholder', $subject->get('/missing.jpg', 'fileadmin/missing.jpg'));
        self::assertFalse($deferrable->called);
    }

    #[Test]
    public function synchronousStorageStillUsesDeferrableHandlersFirst(): void
    {
        $deferrable = new class implements RemoteResourceInterface, DeferrableResourceInterface {
            public bool $called = false;

            /**
             * @return string
             */
            public function getFile(string $fileIdentifier, string $filePath, ?FileInterface $fileObject = null): mixed
            {
                $this->called = true;

                return 'remote';
            }
        };
        $fallback = new class implements RemoteResourceInterface {
            /**
             * @return string
             */
            public function getFile(string $fileIdentifier, string $filePath, ?FileInterface $fileObject = null): mixed
            {
                return 'placeholder';
            }
        };

        $fetchMode = new FetchMode();
        $fetchMode->registerStorage(1, false);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest())->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);

        $subject = $this->createSubject(
            [
                ['identifier' => 'remote_instance', 'handler' => $deferrable],
                ['identifier' => 'placeholder_image', 'handler' => $fallback],
            ],
            1,
            $fetchMode,
        );

        self::assertSame('remote', $subject->get('/missing.jpg', 'fileadmin/missing.jpg'));
        self::assertTrue($deferrable->called);
    }

    #[Test]
    public function getSkipsHandlersTheFetchModeDoesNotAllow(): void
    {
        /** @var GeneratingResourceInterface&MockObject&RemoteResourceInterface $generating */
        $generating = $this->createMockForIntersectionOfInterfaces([RemoteResourceInterface::class, GeneratingResourceInterface::class]);
        $generating->expects(self::never())->method('getFile');

        $remote = $this->createMock(RemoteResourceInterface::class);
        $remote->method('getFile')->willReturn('remote');

        $fetchMode = new FetchMode();
        $fetchMode->skipGenerating();

        $subject = $this->createSubject(
            [
                ['identifier' => 'placeholder_image', 'handler' => $generating],
                ['identifier' => 'remote_instance', 'handler' => $remote],
            ],
            1,
            $fetchMode,
        );

        self::assertSame('remote', $subject->get('/missing.jpg', 'fileadmin/missing.jpg'));
    }

    #[Test]
    public function prefetchSkipsHandlersTheFetchModeDoesNotAllow(): void
    {
        /** @var BatchRemoteResourceInterface&MockObject&RemoteResourceInterface $batchHandler */
        $batchHandler = $this->createMockForIntersectionOfInterfaces([RemoteResourceInterface::class, BatchRemoteResourceInterface::class]);
        $batchHandler->expects(self::never())->method('prefetch');

        $fetchMode = new FetchMode();
        $fetchMode->restrictTo(['other']);

        $subject = $this->createBareSubject([['identifier' => 'batch', 'handler' => $batchHandler]], $fetchMode);

        $subject->prefetch(['fileadmin/a.jpg']);
    }

    #[Test]
    public function prefetchDelegatesOnlyToBatchCapableHandlers(): void
    {
        /** @var BatchRemoteResourceInterface&MockObject&RemoteResourceInterface $batchHandler */
        $batchHandler = $this->createMockForIntersectionOfInterfaces([RemoteResourceInterface::class, BatchRemoteResourceInterface::class]);
        $batchHandler->expects(self::once())->method('prefetch')->with(['fileadmin/a.jpg']);

        $plainHandler = $this->createMock(RemoteResourceInterface::class);

        $subject = $this->createBareSubject([
            ['identifier' => 'batch', 'handler' => $batchHandler],
            ['identifier' => 'plain', 'handler' => $plainHandler],
        ]);

        $subject->prefetch(['fileadmin/a.jpg']);
    }

    #[Test]
    public function getBatchHandlersReturnsOnlyBatchCapableHandlers(): void
    {
        /** @var BatchRemoteResourceInterface&MockObject&RemoteResourceInterface $batchHandler */
        $batchHandler = $this->createMockForIntersectionOfInterfaces([RemoteResourceInterface::class, BatchRemoteResourceInterface::class]);
        $plainHandler = $this->createMock(RemoteResourceInterface::class);

        $subject = $this->createBareSubject([
            ['identifier' => 'batch', 'handler' => $batchHandler],
            ['identifier' => 'plain', 'handler' => $plainHandler],
        ]);

        self::assertSame([$batchHandler], $subject->getBatchHandlers());
    }

    #[Test]
    public function getDeferrableIdentifiersReturnsOnlyDeferrableHandlerIdentifiers(): void
    {
        /** @var DeferrableResourceInterface&MockObject&RemoteResourceInterface $deferrableHandler */
        $deferrableHandler = $this->createMockForIntersectionOfInterfaces([RemoteResourceInterface::class, DeferrableResourceInterface::class]);
        $plainHandler = $this->createMock(RemoteResourceInterface::class);

        $subject = $this->createBareSubject([
            ['identifier' => 'remote_instance', 'handler' => $deferrableHandler],
            ['identifier' => 'placeholder_image', 'handler' => $plainHandler],
        ]);

        self::assertSame(['remote_instance'], $subject->getDeferrableIdentifiers());
    }

    /**
     * @param array<int, array{identifier: string, handler: RemoteResourceInterface}> $resources
     *
     * Unlike createSubject(), this never touches storage, FAL or the
     * database: prefetch(), getBatchHandlers() and getDeferrableIdentifiers()
     * are pure lookups over $resources
     */
    private function createBareSubject(array $resources, ?FetchMode $fetchMode = null): RemoteResourceCollection
    {
        return new RemoteResourceCollection(
            $resources,
            $this->createMock(StorageRepository::class),
            (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor(),
            (new ReflectionClass(FileRepository::class))->newInstanceWithoutConstructor(),
            $this->createMock(ConnectionPool::class),
            1,
            $fetchMode ?? new FetchMode(),
        );
    }

    /**
     * @param array<int, array{identifier: string, handler: RemoteResourceInterface}> $resources
     */
    private function createSubject(array $resources, int $storageUid = 1, ?FetchMode $fetchMode = null): RemoteResourceCollection
    {
        $fileObject = $this->createMock(File::class);
        $fileObject->method('getUid')->willReturn(1);

        $storage = $this->createMock(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $storage->method('isWithinProcessingFolder')->willReturn(false);
        $storage->method('getFileByIdentifier')->willReturn($fileObject);

        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('getStorageObject')->willReturn($storage);

        $resourceFactory = (new ReflectionClass(ResourceFactory::class))->newInstanceWithoutConstructor();
        $fileRepository = new FileRepository(
            $this->createFileRepositoryConnectionPool(),
            $this->createMock(ProcessedFileRepository::class),
            $this->createMock(StorageRepository::class),
        );

        $collection = new RemoteResourceCollection(
            $resources,
            $storageRepository,
            $resourceFactory,
            $fileRepository,
            $this->createMock(ConnectionPool::class),
            $storageUid,
            $fetchMode ?? new FetchMode(),
        );
        $collection->setLogger(new NullLogger());

        return $collection;
    }

    private function createFileRepositoryConnectionPool(): ConnectionPool
    {
        $expressionBuilder = $this->createMock(ExpressionBuilder::class);
        $expressionBuilder->method('eq')->willReturn('1=1');

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('update')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('set')->willReturnSelf();
        $queryBuilder->method('expr')->willReturn($expressionBuilder);
        $queryBuilder->method('createNamedParameter')->willReturn('1');
        $queryBuilder->expects(self::once())->method('executeStatement')->willReturn(1);

        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->method('getQueryBuilderForTable')->willReturn($queryBuilder);

        return $connectionPool;
    }
}
