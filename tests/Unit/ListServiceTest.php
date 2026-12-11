<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\ListService;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

class ListServiceTest extends TestCase
{
    private PDO $db;
    private ListService $service;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->exec(
            'CREATE TABLE entries (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                description TEXT NOT NULL
            )'
        );

        $insert = $this->db->prepare(
            'INSERT INTO entries (name, description) VALUES (:name, :description)'
        );
        foreach ([
            ['Alpha', 'First record'],
            ['Beta', 'Contains needle'],
            ['Gamma needle', 'Third record'],
        ] as $entry) {
            $insert->execute([
                'name' => $entry[0],
                'description' => $entry[1],
            ]);
        }

        $this->service = new ListService($this->db);
    }

    public function testSearchReturnsMatchingRowsAndPaginationMetadata(): void
    {
        $result = $this->service->search(
            'entries',
            ['name', 'description'],
            'needle',
            2,
            1
        );

        $this->assertSame(2, $result['total']);
        $this->assertSame(2, $result['page']);
        $this->assertSame(1, $result['per_page']);
        $this->assertSame(2, $result['last_page']);
        $this->assertSame('Gamma needle', $result['data'][0]['name']);
    }

    public function testEmptySearchReturnsAllRowsForRequestedPage(): void
    {
        $result = $this->service->search('entries', ['name'], '', 2, 2);

        $this->assertSame(3, $result['total']);
        $this->assertSame(2, $result['last_page']);
        $this->assertCount(1, $result['data']);
    }

    public function testCanOrderResultsByAChosenColumn(): void
    {
        $result = $this->service->search('entries', ['name'], '', 1, 3, 'description');

        $this->assertSame('Beta', $result['data'][0]['name']);
        $this->assertSame('Alpha', $result['data'][1]['name']);
        $this->assertSame('Gamma needle', $result['data'][2]['name']);
    }

    public function testCanOrderResultsInDescendingDirection(): void
    {
        $result = $this->service->search(
            'entries',
            ['name'],
            '',
            1,
            3,
            'name',
            'DESC'
        );

        $this->assertSame('Gamma needle', $result['data'][0]['name']);
        $this->assertSame('Beta', $result['data'][1]['name']);
        $this->assertSame('Alpha', $result['data'][2]['name']);
    }

    public function testRejectsInvalidIdentifiersAndPaginationValues(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->search('entries; DROP TABLE entries', ['name']);
    }

    public function testRejectsNonPositivePageSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->search('entries', ['name'], '', 1, 0);
    }

    public function testRejectsInvalidSortDirection(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->search('entries', ['name'], '', 1, 10, null, 'DESC; DROP');
    }
}
