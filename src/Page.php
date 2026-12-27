<?php

declare(strict_types=1);

namespace Permit;

/**
 * One page of a list.
 *
 * @template-covariant T
 * @implements \IteratorAggregate<int, T>
 */
final readonly class Page implements \IteratorAggregate, \Countable
{
    /**
     * @param list<T> $items What this page has, in the order of the reply
     * @param int $page The number of the page, from 1
     * @param int|null $totalCount The items of all pages, or null if the reply has no count
     * @param int|null $pageCount The number of pages, or null if the reply has no count
     */
    public function __construct(
        public array $items,
        public int $page,
        public ?int $totalCount = null,
        public ?int $pageCount = null,
    ) {}

    /**
     * Lets a loop go through the items of this page. It does not read the next page.
     *
     * @return \Iterator<int, T>
     */
    public function getIterator(): \Iterator
    {
        return new \ArrayIterator($this->items);
    }

    /** Returns how many items this page has. */
    public function count(): int
    {
        return \count($this->items);
    }
}
