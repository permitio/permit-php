<?php

declare(strict_types=1);

namespace Permit;

use Permit\Internal\Json\Same;

/**
 * All items of a list. A loop reads each page when it needs it.
 *
 * If the list changes during a loop, the loop can miss an item or give it twice. A loop that
 * deletes the items also changes the list. So read all items first, with `iterator_to_array()`, and
 * then delete them.
 *
 * @template-covariant T
 * @implements \IteratorAggregate<int, T>
 */
final readonly class Paged implements \IteratorAggregate
{
    /**
     * @internal
     *
     * @param \Closure(int): Page<T> $read Reads the page with this number
     */
    public function __construct(private \Closure $read, private int $first) {}

    /**
     * Starts again at the first page each time. The keys count the items from 0.
     *
     * @return \Generator<int, T>
     */
    public function getIterator(): \Generator
    {
        $before = [];
        $repeated = false;
        for ($number = $this->first;; ++$number) {
            $items = ($this->read)($number)->items;
            if ($items === []) {
                return;
            }
            if (Same::values($items, $before)) {
                // New items can move a page back. A server that ignores the number repeats forever.
                if ($repeated) {
                    return;
                }
                $repeated = true;
                continue;
            }
            $repeated = false;
            $before = $items;
            foreach ($items as $item) {
                yield $item;
            }
        }
    }
}
