<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\StaticHelpers;

use function array_diff;
use function array_fill_keys;
use function array_filter;
use function array_intersect;
use function array_unique;
use function array_values;
use function is_array;
use function is_string;

/**
 * Who holds each of the plugin's permissions, by role and by user
 */
class PermissionGrantHelpers
{
    public final const ROLES = 'roles';
    public final const USERS = 'users';

    /**
     * Only the capabilities of the permissions can be granted, whatever
     * the stored grants say, so they can't give any other capability.
     *
     * @param array<string,bool> $userCapabilities
     * @param string[] $permissionCapabilities
     * @param string[] $userRoles
     * @param array{roles:array<string,string[]>,users:array<int,string[]>} $grants
     * @return array<string,bool>
     */
    public static function addGrantedCapabilities(
        array $userCapabilities,
        array $permissionCapabilities,
        array $userRoles,
        int $userID,
        array $grants,
    ): array {
        if (!empty($userCapabilities['manage_options'])) {
            return array_fill_keys($permissionCapabilities, true) + $userCapabilities;
        }
        $grantedCapabilities = $grants[self::USERS][$userID] ?? [];
        foreach ($userRoles as $userRole) {
            $grantedCapabilities = [...$grantedCapabilities, ...($grants[self::ROLES][$userRole] ?? [])];
        }
        return array_fill_keys(
            array_intersect($permissionCapabilities, $grantedCapabilities),
            true
        ) + $userCapabilities;
    }

    /**
     * The stored grants with those of the roles and users shown on the
     * screen replaced by the submitted ones. It keeps whatever the screen
     * doesn't show: other roles and users, and the permissions of an
     * extension that is not active.
     *
     * @param array{roles:array<string,string[]>,users:array<int,string[]>} $storedGrants
     * @param array{roles:array<string,string[]>,users:array<int,string[]>} $submittedGrants
     * @param array{roles:string[],users:int[]} $shownHolders
     * @param string[] $permissionCapabilities
     * @return array{roles:array<string,string[]>,users:array<int,string[]>}
     */
    public static function replaceShownGrants(
        array $storedGrants,
        array $submittedGrants,
        array $shownHolders,
        array $permissionCapabilities,
    ): array {
        $grants = $storedGrants;
        foreach ([self::ROLES, self::USERS] as $holderType) {
            foreach ($shownHolders[$holderType] as $holder) {
                $grants[$holderType][$holder] = [
                    ...array_intersect($permissionCapabilities, $submittedGrants[$holderType][$holder] ?? []),
                    ...array_diff($storedGrants[$holderType][$holder] ?? [], $permissionCapabilities),
                ];
            }
        }
        return self::normalizeGrants($grants);
    }

    /**
     * @return array{roles:array<string,string[]>,users:array<int,string[]>}
     */
    public static function normalizeGrants(mixed $grants): array
    {
        $normalizedGrants = [self::ROLES => [], self::USERS => []];
        if (!is_array($grants)) {
            return $normalizedGrants;
        }
        foreach (self::normalizeHolders($grants[self::ROLES] ?? null) as $role => $capabilities) {
            $normalizedGrants[self::ROLES][(string) $role] = $capabilities;
        }
        foreach (self::normalizeHolders($grants[self::USERS] ?? null) as $userID => $capabilities) {
            if ((int) $userID <= 0) {
                continue;
            }
            $normalizedGrants[self::USERS][(int) $userID] = $capabilities;
        }
        return $normalizedGrants;
    }

    /**
     * @return array<string|int,string[]>
     */
    private static function normalizeHolders(mixed $holders): array
    {
        if (!is_array($holders)) {
            return [];
        }
        $normalizedHolders = [];
        foreach ($holders as $holder => $capabilities) {
            if (!is_array($capabilities)) {
                continue;
            }
            $capabilities = array_values(array_unique(array_filter(
                $capabilities,
                fn (mixed $capability): bool => is_string($capability) && $capability !== ''
            )));
            if ($capabilities === []) {
                continue;
            }
            $normalizedHolders[$holder] = $capabilities;
        }
        return $normalizedHolders;
    }
}
