<?php

declare(strict_types=1);

namespace Tests;

use App\OrderCatalog;
use PHPUnit\Framework\TestCase;

final class OrderCatalogTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/catalog_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents(
            $this->dir . '/demo_orders.csv',
            "order_id,price,customer_state,order_status,delivery_days\nA1,10.5,SP,delivered,5\nA2,20,RJ,shipped,9\nA3,30,SP,delivered,3\n",
        );
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function testLoadsDemoFileAndPaginates(): void
    {
        $catalog = OrderCatalog::fromDirectory($this->dir);
        $this->assertSame('demo_orders.csv', $catalog->source());
        $page = $catalog->page(1, 2);
        $this->assertSame(3, $page['total']);
        $this->assertCount(2, $page['items']);
        $this->assertSame(10.5, $page['items'][0]['price']);
        $this->assertSame(5, $page['items'][0]['delivery_days']);
    }

    public function testSampleFileWinsOverDemo(): void
    {
        file_put_contents($this->dir . '/sample_orders.csv', "order_id,price\nS1,1\n");
        $this->assertSame('sample_orders.csv', OrderCatalog::fromDirectory($this->dir)->source());
    }

    public function testFilterAndFind(): void
    {
        $catalog = OrderCatalog::fromDirectory($this->dir);
        $this->assertSame(2, $catalog->page(1, 10, 'SP')['total']);
        $this->assertSame(1, $catalog->page(1, 10, null, 'shipped')['total']);
        $this->assertSame('A2', $catalog->find('A2')['order_id'] ?? null);
        $this->assertNull($catalog->find('missing'));
    }

    public function testMissingDirectoryGivesEmptyCatalog(): void
    {
        $catalog = OrderCatalog::fromDirectory($this->dir . '/nope');
        $this->assertSame('none', $catalog->source());
        $this->assertSame(0, $catalog->page(1, 10)['total']);
    }
}
