<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Navigation;

/**
 * A published regular page with at least one published list view element, and the lists of those elements in the
 * order they are rendered.
 */
final readonly class ListPage implements \JsonSerializable
{
    /**
     * @param list<ListRef> $lists
     */
    public function __construct(
        public int $id,
        public string $title,
        public string $path,
        public array $lists,
    ) {
    }

    /**
     * @return array{title: string, path: string, lists: list<ListRef>}
     */
    public function jsonSerialize(): array
    {
        return ['title' => $this->title, 'path' => $this->path, 'lists' => $this->lists];
    }
}
