<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Backend;

/**
 * The alias of a job posting, as core's news alias callback decides it: an empty alias is generated from the title,
 * avoiding taken ones; a given alias must not be a number nor taken by another posting.
 */
final class JobAlias
{
    /**
     * @param callable(string): bool $exists whether another posting has the alias
     * @param callable(string, callable(string): bool): string $slug contao.slug's generate(), without options
     *
     * @throws \InvalidArgumentException with the message for the editor
     */
    public static function resolve(string $value, string $title, callable $exists, callable $slug): string
    {
        if ($value === '') {
            $value = $slug($title, $exists);

            if ($value === '') {
                throw new \InvalidArgumentException('The title gives no alias: please enter an alias.');
            }

            return $value;
        }

        if (\preg_match('/^[1-9]\d*$/', $value)) {
            throw new \InvalidArgumentException(\sprintf('The alias "%s" is a number: please add letters.', $value));
        }

        if ($exists($value)) {
            throw new \InvalidArgumentException(\sprintf('The alias "%s" is already in use.', $value));
        }

        return $value;
    }
}
