<?php

namespace App\Helpers;

use App\Enums\ePermission;
use App\Enums\ModuleEnums;

final class PermissionModuleMapper
{
    /** Module labels that have no ModuleEnums case. */
    private const EXTRA_MODULE_LABELS = ['visibility' => 'Data visibility'];

    /** @var array<string, string> */
    private const VISIBILITY_TOGGLE_LABELS = [
        'visibility.monetary' => 'See institution-level amounts (totals, targets, progress)',
        'visibility.individual_records' => 'See individual donor and alumni records',
    ];

    /**
     * @return list<string>
     */
    public static function orderedModuleKeys(): array
    {
        return [
            'dashboard',
            'alumni',
            'constituent_management',
            'fundraising',
            'donation',
            'communications',
            'crm',
            'events',
            'reporting',
            'user_management',
            'mentorship',
            'networking',
            'custom_field',
            'audit_trail',
            'notification',
            'system_configuration',
            'constituency_type',
            'donor_tier',
            'project_management',
            'research_management',
            'tertiary_institution',
            'department',
            'visibility',
        ];
    }

    public static function moduleKeyForPermissionName(string $name): string
    {
        $prefix = explode('.', $name, 2)[0] ?? '';

        return match ($prefix) {
            'dashboard' => 'dashboard',
            'alumni' => 'alumni',
            'constituents' => 'constituent_management',
            'campaigns' => 'fundraising',
            'donations' => 'donation',
            'communications' => 'communications',
            'crm' => 'crm',
            'events' => 'events',
            'reports' => 'reporting',
            'projects' => 'project_management',
            'research' => 'research_management',
            'roles', 'admins' => 'user_management',
            'mentorship' => 'mentorship',
            'networking' => 'networking',
            'custom_fields' => 'custom_field',
            'audit_trail' => 'audit_trail',
            'notifications' => 'notification',
            'system_configuration' => 'system_configuration',
            'constituency_types' => 'constituency_type',
            'donor_tiers' => 'donor_tier',
            'tertiary_institutions' => 'tertiary_institution',
            'departments' => 'department',
            'visibility' => 'visibility',
            default => 'other',
        };
    }

    /**
     * @return list<array{key: string, label: string, permissions: list<array{name: string}>}>
     */
    public static function groupedApiPermissions(): array
    {
        $buckets = [];

        foreach (ePermission::cases() as $perm) {
            $key = self::moduleKeyForPermissionName($perm->value);
            if (! isset($buckets[$key])) {
                $buckets[$key] = [];
            }
            $buckets[$key][] = ['name' => $perm->value];
        }

        $order = array_merge(self::orderedModuleKeys(), ['other']);
        $out = [];

        foreach ($order as $key) {
            if (empty($buckets[$key])) {
                continue;
            }
            $out[] = [
                'key' => $key,
                'label' => $key === 'other'
                    ? 'Other'
                    : (ModuleEnums::tryFrom($key)?->label() ?? self::EXTRA_MODULE_LABELS[$key] ?? $key),
                'permissions' => $buckets[$key],
            ];
            unset($buckets[$key]);
        }

        foreach ($buckets as $key => $perms) {
            if ($perms === []) {
                continue;
            }
            $out[] = [
                'key' => $key,
                'label' => ModuleEnums::tryFrom($key)?->label() ?? self::EXTRA_MODULE_LABELS[$key] ?? $key,
                'permissions' => $perms,
            ];
        }

        return $out;
    }

    /**
     * @param  list<string>  $permissionNames
     * @return list<array{key: string, label: string, permissions: list<array{name: string}>}>
     */
    public static function groupedApiPermissionsForNames(array $permissionNames): array
    {
        if ($permissionNames === []) {
            return [];
        }

        $nameSet = array_flip($permissionNames);

        $out = [];
        foreach (self::groupedApiPermissions() as $module) {
            $perms = array_values(array_filter(
                $module['permissions'],
                fn (array $p): bool => isset($nameSet[$p['name']])
            ));
            if ($perms !== []) {
                $out[] = [
                    'key' => $module['key'],
                    'label' => $module['label'],
                    'permissions' => $perms,
                ];
            }
        }

        return $out;
    }

    /**
     * The Create/Read/Update/Delete grid the role form renders: one row per module, one cell per
     * action listing every permission that cell toggles (User Management spans roles.* and admins.*).
     *
     * @param  list<string>  $grantedNames
     * @return list<array{key: string, label: string, actions: array<string, array{names: list<string>, granted: bool}|null>}>
     */
    public static function matrix(array $grantedNames = []): array
    {
        $granted = array_flip($grantedNames);
        $labels = [
            'alumni' => 'Alumni Management',
            'constituent_management' => 'Constituent Management',
            'fundraising' => 'Fundraising Campaign',
            'user_management' => 'User Management',
            'audit_trail' => 'Audit Trail',
            'system_configuration' => 'System Configuration',
            'custom_field' => 'Custom Field',
            'constituency_type' => 'Constituency Type Configuration',
            'donor_tier' => 'Donation Tier Configuration',
            'tertiary_institution' => 'Tertiary Institutions',
            'department' => 'Departments',
        ];

        $crudModules = array_filter(self::groupedApiPermissions(), fn (array $module): bool => $module['key'] !== 'visibility');

        return array_map(function (array $module) use ($granted, $labels): array {
            $actions = [];
            foreach (['create', 'read', 'update', 'delete'] as $action) {
                $names = array_values(array_map(
                    fn (array $permission): string => $permission['name'],
                    array_filter($module['permissions'], fn (array $permission): bool => str_ends_with($permission['name'], '.'.$action)),
                ));

                $actions[$action] = $names === [] ? null : [
                    'names' => $names,
                    'granted' => count(array_filter($names, fn (string $name): bool => isset($granted[$name]))) === count($names),
                ];
            }

            return [
                'key' => $module['key'],
                'label' => $labels[$module['key']] ?? $module['label'],
                'actions' => $actions,
            ];
        }, array_values($crudModules));
    }

    /**
     * ModuleEnums keys the actor holds at least one permission for, used to scope cross-module
     * data (e.g. notifications) to what their role can actually open.
     *
     * @param  list<string>  $permissionNames
     * @return list<string>
     */
    public static function accessibleModuleKeys(array $permissionNames): array
    {
        return array_values(array_unique(array_map(
            fn (string $name): string => self::moduleKeyForPermissionName($name),
            $permissionNames
        )));
    }

    /**
     * Permission-gated ModuleEnums keys the given permission set holds none of (ungated modules
     * like authentication/settings stay visible to everyone, since there's nothing to deny).
     *
     * @param  list<string>  $permissionNames
     * @return list<string>
     */
    public static function restrictedModuleKeys(array $permissionNames): array
    {
        $gated = self::accessibleModuleKeys(array_map(
            fn (ePermission $permission): string => $permission->value,
            ePermission::cases()
        ));

        return array_values(array_diff($gated, self::accessibleModuleKeys($permissionNames)));
    }

    /**
     * On/off switches that sit beside the CRUD grid in the role form.
     *
     * @param  list<string>  $grantedNames
     * @return list<array{name: string, label: string, granted: bool}>
     */
    public static function visibilityToggles(array $grantedNames = []): array
    {
        return array_map(fn (string $name, string $label): array => [
            'name' => $name,
            'label' => $label,
            'granted' => in_array($name, $grantedNames, true),
        ], array_keys(self::VISIBILITY_TOGGLE_LABELS), self::VISIBILITY_TOGGLE_LABELS);
    }
}
