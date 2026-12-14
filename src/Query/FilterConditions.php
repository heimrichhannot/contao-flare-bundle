<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query;

/**
 * The product of one proposition: the alias of the table it filters, its SQL with column tokens
 * ({@see ColumnToken}) still in place, the bound parameters and their types, and the names (`alias.column`) the SQL
 * uses.
 */
readonly class FilterConditions
{
    /** @var list<string> */
    private array $names;

    /**
     * @param string $targetAlias The alias of the table the proposition filters.
     * @param string $sql The conditions, with column tokens.
     * @param array $params The bound parameters by name.
     * @param array $types The parameter types by name.
     * @param list<string> $names The `alias.column` names the SQL uses; duplicates are dropped.
     *
     * @internal Only the conditions builder and the framework's tests construct one.
     */
    public function __construct(
        private string $targetAlias,
        private string $sql,
        private array  $params,
        private array  $types,
        array          $names = [],
    ) {
        $this->names = \array_values(\array_unique($names));
    }

    public function getTargetAlias(): string
    {
        return $this->targetAlias;
    }

    public function getParams(): array
    {
        return $this->params;
    }

    public function getSql(): string
    {
        return $this->sql;
    }

    public function getTypes(): array
    {
        return $this->types;
    }

    /**
     * @return list<string> 'alias.column', distinct, in recording order
     */
    public function getNames(): array
    {
        return $this->names;
    }

    /**
     * @return list<string> the target alias, then the aliases of the names, distinct
     */
    public function getReferences(): array
    {
        $references = [$this->targetAlias];

        foreach ($this->names as $name) {
            $references[] = \explode('.', $name, 2)[0];
        }

        return \array_values(\array_unique($references));
    }

    /**
     * Re-keys the parameters the SQL references with the prefix, so that the conditions of several propositions can
     * share one query. Target alias and names stay as they are.
     *
     * @internal The framework scopes the parameters when it assembles a query.
     *
     * @throws \InvalidArgumentException If the prefix holds anything but alphanumeric characters and underscores.
     */
    public function prefixed(string $prefix): self
    {
        if (!\preg_match('/^[a-zA-Z0-9_]+$/', $prefix)) {
            throw new \InvalidArgumentException(\sprintf(
                'Invalid prefix "%s": alphanumeric characters and underscores only.', $prefix,
            ));
        }

        $prefix = '_' . \trim($prefix, '_') . '_';
        $parameters = [];
        $types = [];

        $sql = \preg_replace_callback(
            '/:([A-Za-z0-9_]+)\b/',
            function (array $matches) use ($prefix, &$parameters, &$types): string
            {
                $paramName = $matches[1];

                if (isset($this->params[$paramName]))
                {
                    $uniqueName = $prefix . $paramName;

                    $parameters[$uniqueName] = $this->params[$paramName];
                    $types[$uniqueName] = $this->types[$paramName];

                    return ':' . $uniqueName;
                }

                return $matches[0];
            },
            $this->sql,
        );

        return new self($this->targetAlias, $sql, $parameters, $types, $this->names);
    }
}
