<?php

declare(strict_types=1);

namespace PoPSchema\SchemaCommons\Services;

use PoPSchema\SchemaCommons\StaticHelpers\RegexHelpers;
use PoPSchema\SchemaCommons\Enums\Behaviors;

use function array_filter;
use function array_map;
use function trim;
use function str_starts_with;
use function str_ends_with;
use function preg_match;
use function count;
use function strtolower;

class AllowOrDenySettingsService implements AllowOrDenySettingsServiceInterface
{
    /**
     * Check if the allow/denylist validation fails
     * Compare for full match or regex
     *
     * @param string[] $entries
     */
    public function isEntryAllowed(string $name, array $entries, Behaviors $behavior): bool
    {
        if ($entries === []) {
            return $behavior === Behaviors::DENY;
        }
        $normalizedName = $this->normalizeEntryName($name);
        $matchResults = array_filter(array_map(
            function (string $termOrRegex) use ($name, $normalizedName): bool {
                // Remove whitespaces at either end of the string
                $termOrRegex = trim($termOrRegex);

                // Check if it is a regex expression
                if (
                    (str_starts_with($termOrRegex, '/') && str_ends_with($termOrRegex, '/'))
                    || (str_starts_with($termOrRegex, '#') && str_ends_with($termOrRegex, '#'))
                ) {
                    /**
                     * An entry that is not a valid regex matches nothing,
                     * without PHP warning about it on every check.
                     */
                    $regex = $termOrRegex . 'i';
                    if (!RegexHelpers::isValidRegex($regex)) {
                        return false;
                    }
                    return preg_match($regex, $name) === 1
                        || preg_match($regex, $normalizedName) === 1;
                }
                // Check it's a full match
                return $this->normalizeEntryName($termOrRegex) === $normalizedName;
            },
            $entries
        ));
        if (
            ($behavior === Behaviors::ALLOW && count($matchResults) === 0)
            || ($behavior === Behaviors::DENY && count($matchResults) > 0)
        ) {
            return false;
        }
        return true;
    }

    protected function normalizeEntryName(string $name): string
    {
        return strtolower(trim($name));
    }
}
