<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Navigation;

/**
 * A list shown by a list view element: its title, type (with its translated label) and table, or a marker for an
 * element whose list does not exist.
 */
final readonly class ListRef implements \JsonSerializable
{
    public function __construct(
        public ?int $id,
        public string $title,
        public string $type,
        public string $typeLabel,
        public string $table,
        public bool $missing,
    ) {
    }

    public static function missing(): self
    {
        return new self(null, '', '', '', '', true);
    }

    /**
     * The type label adds something unless the list is missing, the label is empty or it repeats the title.
     */
    public function showsTypeLabel(): bool
    {
        if ($this->missing || '' === trim($this->typeLabel)) {
            return false;
        }

        return mb_strtolower(trim($this->typeLabel)) !== mb_strtolower(trim($this->title));
    }

    /**
     * @return array{title: string, type: string, typeLabel: string, table: string, missing: bool}
     */
    public function jsonSerialize(): array
    {
        return [
            'title' => $this->title,
            'type' => $this->type,
            'typeLabel' => $this->typeLabel,
            'table' => $this->table,
            'missing' => $this->missing,
        ];
    }
}
