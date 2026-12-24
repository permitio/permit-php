<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Page;
use Permit\Paged;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Page too. */
final class PagedTest extends TestCase
{
    /** @var list<int> The numbers of the pages that were read */
    private array $read = [];

    #[Test]
    public function aPageHasItsItems(): void
    {
        $page = new Page(['a', 'b'], 3, 12, 6);

        self::assertCount(2, $page);
        self::assertSame(['a', 'b'], iterator_to_array($page));
        self::assertSame(['a', 'b'], $page->items);
        self::assertSame([3, 12, 6], [$page->page, $page->totalCount, $page->pageCount]);
        self::assertNull((new Page([], 1))->totalCount);
        self::assertNull((new Page([], 1))->pageCount);
    }

    /** @return iterable<string, array{list<list<string>>, list<string>, list<int>}> */
    public static function lists(): iterable
    {
        yield 'no page' => [[], [], [1]];
        yield 'one page' => [[['a', 'b']], ['a', 'b'], [1, 2]];
        yield 'a short page before a longer one' => [
            [['a'], ['b', 'c'], ['d']],
            ['a', 'b', 'c', 'd'],
            [1, 2, 3, 4],
        ];
        yield 'a page that comes twice' => [
            [['a', 'b'], ['a', 'b'], ['c'], ['d'], ['d'], ['e']],
            ['a', 'b', 'c', 'd', 'e'],
            [1, 2, 3, 4, 5, 6, 7],
        ];
        yield 'a page that always comes' => [
            [['a'], ['a'], ['a'], ['a'], ['a']],
            ['a'],
            [1, 2, 3],
        ];
        yield 'the same items in another order' => [
            [['a', 'b'], ['b', 'a']],
            ['a', 'b', 'b', 'a'],
            [1, 2, 3],
        ];
    }

    /**
     * @param list<list<string>> $pages
     * @param list<string> $items
     * @param list<int> $read
     */
    #[Test]
    #[DataProvider('lists')]
    public function readsUntilAPageIsEmpty(array $pages, array $items, array $read): void
    {
        self::assertSame($items, iterator_to_array($this->paged($pages)));
        self::assertSame($read, $this->read);
    }

    #[Test]
    public function readsAPageWhenTheLoopGetsThere(): void
    {
        $paged = $this->paged([['a', 'b'], ['c']]);

        self::assertSame([], $this->read);
        foreach ($paged as $index => $item) {
            if ($index === 1) {
                break;
            }
        }
        self::assertSame([1], $this->read);
    }

    #[Test]
    public function startsAgainForEachLoop(): void
    {
        $paged = $this->paged([[], [], ['x'], ['y']], first: 3);

        self::assertSame(['x', 'y'], iterator_to_array($paged));
        self::assertSame(['x', 'y'], iterator_to_array($paged));
        self::assertSame([3, 4, 5, 3, 4, 5], $this->read);
    }

    #[Test]
    public function endsWithAnErrorThatAPageThrows(): void
    {
        $paged = new Paged(static fn(int $number): Page => $number === 1
            ? new Page(['a'], 1)
            : throw new \RuntimeException('page 2 failed'), 1);
        $seen = [];

        try {
            foreach ($paged as $item) {
                $seen[] = $item;
            }
            self::fail('The error was not thrown.');
        } catch (\RuntimeException $e) {
            self::assertSame('page 2 failed', $e->getMessage());
        }
        self::assertSame(['a'], $seen);
    }

    /**
     * @param list<list<string>> $pages
     * @return Paged<string>
     */
    private function paged(array $pages, int $first = 1): Paged
    {
        return new Paged(function (int $number) use ($pages): Page {
            $this->read[] = $number;

            return new Page($pages[$number - 1] ?? [], $number);
        }, $first);
    }
}
