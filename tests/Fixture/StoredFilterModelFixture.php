<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Fixture;

use HeimrichHannot\FlareBundle\Model\FilterModel;
use HeimrichHannot\FlareBundle\Model\ListModel;

/**
 * A FilterModel that Contao's static finders find without a database: register it as the class of `tl_flare_filter`
 * in `$GLOBALS['TL_MODELS']`, {@see self::store()} the rows and {@see self::clear()} them afterwards. Its `pid`
 * relation resolves to the given list.
 */
class StoredFilterModelFixture extends FilterModel
{
    /** @var array<int, self> */
    private static array $stored = [];

    /**
     * @param array<string, mixed> $row
     */
    public function __construct(array $row, private readonly ?ListModel $list = null)
    {
        $this->arrData = $row;
    }

    public static function store(int $id, self $model): void
    {
        self::$stored[$id] = $model;
    }

    public static function clear(): void
    {
        self::$stored = [];
    }

    public static function findByPk($varValue, array $arrOptions = []): ?self
    {
        return self::$stored[(int) $varValue] ?? null;
    }

    public function getRelated($strKey, array $arrOptions = []): ?ListModel
    {
        return $this->list;
    }
}
