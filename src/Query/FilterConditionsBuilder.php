<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\Expression\CompositeExpression;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder;
use HeimrichHannot\FlareBundle\Exception\AbortFilteringException;
use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\Util\SqlHelper;

class FilterConditionsBuilder
{
    private ExpressionBuilder $expr;
    private array $conditions = [];
    private array $parameters = [];
    private array $types = [];

    /**
     * The `alias.column` names {@see self::column()} handed out. {@see self::clear()} and {@see self::reset()} keep
     * them: a token handed out before may still be written into SQL afterwards, a name too many is harmless.
     *
     * @var list<string>
     */
    private array $names = [];

    /**
     * @param Connection $connection The DBAL Connection.
     * @param string $alias The unquoted alias of the table to be filtered.
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string     $alias,
    ) {}

    public function expr(): ExpressionBuilder
    {
        return $this->expr ??= $this->connection->createExpressionBuilder();
    }

    public function alias(): string
    {
        return $this->alias;
    }

    /**
     * Returns a placeholder for a column of the current table alias and records its name. The query's compile step
     * replaces the placeholder by the column's SQL; use it inside SQL text and `expr()` arguments only.
     *
     * @param string $column The column name.
     * @return string The column token, e.g. `{{main.title}}`.
     * @throws FilterException If the column name contains invalid characters.
     */
    public function column(string $column): string
    {
        if (!\preg_match('/^[a-zA-Z0-9_]+\z/', $column)) {
            throw new FilterException(
                'Invalid column name: only alphanumeric characters and underscores are allowed.',
                method: __METHOD__,
            );
        }

        $alias = $this->alias();
        $name = "{$alias}.{$column}";

        if (!\in_array($name, $this->names, true)) {
            $this->names[] = $name;
        }

        return ColumnToken::name($alias, $column);
    }

    /**
     * Aborts the filtering process.
     *
     * This method is typically used when a certain condition is met that requires
     * the filtering to stop and return an empty result set.
     *
     * @noinspection RedundantSuppression, PhpDocMissingThrowsInspection
     * @throws never {@see AbortFilteringException}
     */
    public static function abort(): never
    {
        /** @noinspection PhpUnhandledExceptionInspection */
        throw new AbortFilteringException;
    }

    public function clear(): void
    {
        $this->conditions = [];
        $this->parameters = [];
        $this->types = [];
    }

    public function where(string|CompositeExpression $query, ?array $params = null): static
    {
        $this->conditions[] = $query;

        foreach ($params ?? [] as $key => $value) {
            $this->setParameter($key, $value);
        }

        return $this;
    }

    public function whereAnd(string|CompositeExpression ...$conditions): static
    {
        if (!$conditions) {
            return $this;
        }

        $this->conditions[] = $this->expr()->and(...$conditions);

        return $this;
    }

    public function whereOr(string|CompositeExpression ...$conditions): static
    {
        if (!$conditions) {
            return $this;
        }

        $this->conditions[] = $this->expr()->or(...$conditions);

        return $this;
    }

    public function whereInSerialized(array|int|string $find, string $column): static
    {
        return $this->where(SqlHelper::findInSerializedArrayColumn($find, $this->column($column), $this->connection));
    }

    public function setParameter(
        string                                    $param,
        string|int|array                          $value,
        ParameterType|ArrayParameterType|int|null $type = null,
    ): static {
        $param = \ltrim($param, ':');

        if (!\preg_match('/^[a-zA-Z0-9_]+$/', $param)) {
            throw new \InvalidArgumentException(\sprintf(
                'Invalid parameter name "%s": alphanumeric characters and underscores only.', $param,
            ));
        }

        if (\is_array($value) && !$value) {
            throw new \InvalidArgumentException(\sprintf(
                'Invalid parameter value for "%s": arrays must not be empty.', $param,
            ));
        }

        $type ??= $this->tryGetPDOType($value);

        if (\is_null($type)) {
            throw new \InvalidArgumentException(\sprintf(
                'PDO parameter type of "%s" cannot be guessed. Please provide a type explicitly.', $param,
            ));
        }

        $this->parameters[$param] = $value;
        $this->types[$param] = $type;

        return $this;
    }

    public function reset(): void
    {
        $this->conditions = [];
        $this->parameters = [];
        $this->types = [];
    }

    protected function tryGetPDOType(mixed $value): ParameterType|ArrayParameterType|int|null
    {
        if (\is_null($value)) {
            return ParameterType::NULL;
        }

        if (\is_int($value)) {
            return ParameterType::INTEGER;
        }

        if (\is_bool($value)) {
            return ParameterType::BOOLEAN;
        }

        if (\is_scalar($value))
            // float and string remain of the scalar types (bool and int are already checked)
        {
            return ParameterType::STRING;
        }

        if (\is_array($value) && $value)
        {
            $allInt = true;
            $allStr = true;

            foreach ($value as $v)
            {
                if ($notInt = !\is_int($v)) {
                    $allInt = false;
                }

                // Allowed: scalar, null, object with __toString method
                if ($notStr = !(\is_scalar($v) || \is_null($v) || $v instanceof \Stringable)) {
                    $allStr = false;
                }

                if ($notInt && $notStr) {
                    return null;
                }
            }

            if ($allInt) {
                return ArrayParameterType::INTEGER;
            }

            if ($allStr) {
                return ArrayParameterType::STRING;
            }

            return null;
        }

        return null;
    }

    public function getConditions(): array
    {
        return $this->conditions;
    }

    public function setConditions(array $conditions): void
    {
        $this->conditions = $conditions;
    }

    public function getParameters(): array
    {
        return $this->parameters;
    }

    public function setParameters(array $parameters): void
    {
        foreach ($parameters as $key => $value) {
            $this->setParameter($key, $value);
        }
    }

    public function build(?string $prefix): FilterConditions
    {
        $alias = $this->alias();

        if (!$this->conditions) {
            return new FilterConditions($alias, '', [], [], $this->names);
        }

        $cond = $this->expr()->and(...$this->conditions);
        $conditions = new FilterConditions($alias, (string) $cond, $this->parameters, $this->types, $this->names);

        return $prefix === null ? $conditions : $conditions->prefixed($prefix);
    }
}
