<?php

namespace Tests\Unit\API\Presenter;

use Phaseolies\Support\Presenter\PresenterBundle;
use Phaseolies\Support\Presenter\Presenter;
use Phaseolies\Support\Collection;
use Phaseolies\Http\Request;
use Phaseolies\DI\Container;
use PHPUnit\Framework\TestCase;

class PresenterBundleTest extends TestCase
{
    private $container;

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        // Bindings are per-instance now (see [[ArchNotes]] in
        // DI/Container.php), so this container must be activated for the
        // global app()/request() helpers under test to see it.
        $this->container = new Container();
        Container::setInstance($this->container);
        $this->container->bind('request', fn() => new Request());
    }

    protected function tearDown(): void
    {
        Container::forgetInstance();
    }

    protected function createTestPresenterClass()
    {
        return new class(['id' => 1]) extends Presenter {
            protected function toArray(): array
            {
                return [
                    'id' => $this->presenter['id'] ?? null,
                    'name' => $this->presenter['name'] ?? null,
                    'email' => $this->presenter['email'] ?? null,
                ];
            }
        };
    }

    protected function createTestPresenterBundle($data, $presenterClass = null)
    {
        $presenterClass = $presenterClass ?? $this->createTestPresenterClass();
        return new PresenterBundle($data, get_class($presenterClass));
    }

    public function testInitializationWithArray()
    {
        $data = [['id' => 1], ['id' => 2]];
        $bundle = $this->createTestPresenterBundle($data);

        $this->assertInstanceOf(PresenterBundle::class, $bundle);
    }

    public function testInitializationWithCollection()
    {
        $presenterClass = $this->createTestPresenterClass();
        $collection = new Collection(get_class($presenterClass), [['id' => 1], ['id' => 2]]);
        $bundle = new PresenterBundle($collection, get_class($presenterClass));

        $this->assertInstanceOf(PresenterBundle::class, $bundle);
    }

    public function testInitializationWithPaginatedArray()
    {
        $data = [
            'data' => [['id' => 1], ['id' => 2]],
            'current_page' => 1,
            'per_page' => 15,
            'total' => 30
        ];
        $bundle = $this->createTestPresenterBundle($data);

        $this->assertInstanceOf(PresenterBundle::class, $bundle);
        $result = $bundle->toPaginatedResponse();
        $this->assertArrayHasKey('meta', $result);
        $this->assertEquals(1, $result['meta']['current_page']);
    }

    public function testExceptMethod()
    {
        $data = [['id' => 1, 'name' => 'Test', 'email' => 'test@example.com']];
        $bundle = $this->createTestPresenterBundle($data);

        $result = $bundle->except(['email'])->jsonSerialize();
        $this->assertArrayHasKey(0, $result);
        $this->assertArrayHasKey('id', $result[0]);
        $this->assertArrayHasKey('name', $result[0]);
        $this->assertArrayNotHasKey('email', $result[0]);
    }

    public function testOnlyMethod()
    {
        $data = [['id' => 1, 'name' => 'Test', 'email' => 'test@example.com']];
        $bundle = $this->createTestPresenterBundle($data);

        $result = $bundle->only(['id'])->jsonSerialize();
        $this->assertArrayHasKey(0, $result);
        $this->assertArrayHasKey('id', $result[0]);
        $this->assertArrayNotHasKey('name', $result[0]);
        $this->assertArrayNotHasKey('email', $result[0]);
    }

    public function testPreserveKeys()
    {
        $data = ['a' => ['id' => 1], 'b' => ['id' => 2]];
        $bundle = $this->createTestPresenterBundle($data);

        $result = $bundle->preserveKeys()->jsonSerialize();
        $this->assertArrayHasKey('a', $result);
        $this->assertArrayHasKey('b', $result);
    }

    public function testLazySerialization()
    {
        $data = [['id' => 1], ['id' => 2], ['id' => 3]];
        $bundle = $this->createTestPresenterBundle($data);

        $result = $bundle->lazy()->jsonSerialize();
        $this->assertCount(3, $result);
    }

    public function testJsonSerializeWithOnlyAndExcept()
    {
        $data = [
            ['id' => 1, 'name' => 'Test 1', 'email' => 'test1@example.com'],
            ['id' => 2, 'name' => 'Test 2', 'email' => 'test2@example.com']
        ];
        $bundle = $this->createTestPresenterBundle($data);

        $result = $bundle->only(['id', 'name'])->except(['name'])->jsonSerialize();
        $this->assertCount(2, $result);
        $this->assertArrayHasKey('id', $result[0]);
        $this->assertArrayNotHasKey('name', $result[0]);
        $this->assertArrayNotHasKey('email', $result[0]);
    }

    public function testIsPaginatedArrayDetection()
    {
        $paginatedData = [
            'data' => [['id' => 1]],
            'current_page' => 1,
            'total' => 10
        ];
        $bundle = $this->createTestPresenterBundle([]);

        $reflection = new \ReflectionClass($bundle);
        $method = $reflection->getMethod('isPaginatedArray');

        $this->assertTrue($method->invoke($bundle, $paginatedData));
        $this->assertFalse($method->invoke($bundle, [['id' => 1]]));
    }

    public function testExtractPaginationMeta()
    {
        $paginatedData = [
            'data' => [['id' => 1], ['id' => 2]],
            'current_page' => 2,
            'per_page' => 2,
            'total' => 10,
            'last_page' => 5
        ];
        $bundle = $this->createTestPresenterBundle([]);

        $reflection = new \ReflectionClass($bundle);
        $method = $reflection->getMethod('extractPaginationMeta');

        $meta = $method->invoke($bundle, $paginatedData);

        $this->assertEquals(2, $meta['current_page']);
        $this->assertEquals(2, $meta['per_page']);
        $this->assertEquals(10, $meta['total']);
        $this->assertEquals(5, $meta['last_page']);
        $this->assertNotNull($meta['next_page_url']);
        $this->assertNotNull($meta['previous_page_url']);
    }

    public function testMetaOfAnUncountedPageHasNoTotal(): void
    {
        $meta = $this->createTestPresenterBundle([
            'data' => [['id' => 1]],
            'first_page_url' => '/users?page=1',
            'next_page_url' => '/users?page=3',
            'previous_page_url' => '/users?page=1',
            'path' => '/users',
            'from' => 2,
            'to' => 2,
            'per_page' => 1,
            'current_page' => 2,
            'has_more' => true,
        ])->jsonSerialize()['meta'];

        $this->assertTrue($meta['has_more']);
        $this->assertSame('/users?page=3', $meta['next_page_url']);
        $this->assertSame([], array_intersect(['total', 'last_page', 'last_page_url'], array_keys($meta)));
    }

    public function testPaginatedBundleIsReadyToReturnDirectly(): void
    {
        $data = [
            'data' => [['id' => 1]],
            'current_page' => 1,
            'per_page' => 1,
            'total' => 2,
            'last_page' => 2,
            'path' => '/users',
        ];

        $result = $this->createTestPresenterBundle($data)->only('id')->jsonSerialize();

        $this->assertSame([['id' => 1]], $result['data']);
        $this->assertSame(1, $result['meta']['current_page']);
    }

    public function testNestedPaginationMetadataAndProvidedUrlsArePreserved(): void
    {
        $data = [
            'data' => [['id' => 1]],
            'meta' => [
                'current_page' => 2,
                'per_page' => 1,
                'total' => 3,
                'last_page' => 3,
                'path' => '/users?filter=active',
                'first_page_url' => '/users?filter=active&page=1',
                'last_page_url' => '/users?filter=active&page=3',
                'next_page_url' => '/users?filter=active&page=3',
                'previous_page_url' => '/users?filter=active&page=1',
            ],
        ];

        $meta = $this->createTestPresenterBundle($data)->paginate()['meta'];

        $this->assertSame(2, $meta['current_page']);
        $this->assertSame('/users?filter=active&page=1', $meta['first_page_url']);
        $this->assertSame('/users?filter=active&page=3', $meta['next_page_url']);
        $this->assertSame('/users?filter=active&page=1', $meta['previous_page_url']);
    }

    public function testPaginationCanBeSerializedWithoutAnHttpRequest(): void
    {
        Container::forgetInstance();

        $bundle = new PresenterBundle([
            'data' => [['id' => 1]],
            'current_page' => 1,
            'per_page' => 1,
            'total' => 2,
            'last_page' => 2,
            'path' => '/users',
        ], get_class($this->createTestPresenterClass()));

        $meta = $bundle->paginate()['meta'];

        $this->assertSame('/users?page=2', $meta['next_page_url']);
        $this->assertNull($meta['previous_page_url']);
    }

    public function testToIterableYieldsTransformedResources(): void
    {
        $bundle = $this->createTestPresenterBundle([['id' => 1], ['id' => 2]])
            ->only('id');

        $iterable = $bundle->toIterable();

        $this->assertInstanceOf(\Generator::class, $iterable);
        $this->assertSame([['id' => 1], ['id' => 2]], iterator_to_array($iterable));
    }

    public function testInvalidPresenterClassThrowsException(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PresenterBundle([], \stdClass::class);
    }

    public function testInvalidCollectionTypeThrowsException()
    {
        $this->expectException(\InvalidArgumentException::class);

        $presenterClass = $this->createTestPresenterClass();
        new PresenterBundle('invalid', get_class($presenterClass));
    }
}
