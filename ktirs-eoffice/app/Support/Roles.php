<?php

namespace App\Support;

/**
 * Functional roles (held in addition to a rank) and the permissions they grant.
 * Stored with spatie/laravel-permission; this class is the single source of names.
 */
final class Roles
{
    public const SUPER_ADMIN = 'super_admin';

    public const HR = 'hr';

    public const REGISTRY = 'registry';

    public const SECRETARY = 'secretary';

    public const AUDITOR = 'auditor';

    // Permissions
    public const MANAGE_USERS = 'manage users';

    public const MANAGE_ORG = 'manage organisation';

    public const MANAGE_SETTINGS = 'manage settings';

    public const MANAGE_DELEGATIONS = 'manage delegations';

    public const VIEW_AUDIT_LOG = 'view audit log';

    public const AUDIT_DOCUMENTS = 'audit documents';

    public const AUDIT_CONFIDENTIAL = 'audit confidential documents';

    public const MANAGE_REGISTRY = 'manage registry';

    public const HANDLE_HR = 'handle hr requests';

    /** Open files, keep the file register, issue and receive files. */
    public const MANAGE_FILES = 'manage files';

    /** Register and maintain staff records, postings, status, leave. */
    public const MANAGE_STAFF = 'manage staff records';

    /** Read the full nominal roll (without editing). */
    public const VIEW_STAFF = 'view staff records';

    public static function labels(): array
    {
        return [
            self::SUPER_ADMIN => 'Super Admin (ICT)',
            self::HR => 'HR',
            self::REGISTRY => 'Registry/Records Officer',
            self::SECRETARY => 'Secretary/PA',
            self::AUDITOR => 'Auditor (document audit rights)',
        ];
    }

    public static function label(string $role): string
    {
        return self::labels()[$role] ?? $role;
    }

    /** @return array<string, string[]> role => permissions */
    public static function matrix(): array
    {
        return [
            self::SUPER_ADMIN => [
                self::MANAGE_USERS,
                self::MANAGE_ORG,
                self::MANAGE_SETTINGS,
                self::MANAGE_DELEGATIONS,
                self::VIEW_AUDIT_LOG,
            ],
            self::HR => [self::HANDLE_HR, self::MANAGE_STAFF, self::VIEW_STAFF],
            self::REGISTRY => [self::MANAGE_REGISTRY, self::MANAGE_FILES],
            self::SECRETARY => [],
            // Explicit audit rights over non-confidential documents. Confidential
            // access is a separate permission granted directly to a named user.
            self::AUDITOR => [self::AUDIT_DOCUMENTS, self::VIEW_AUDIT_LOG, self::VIEW_STAFF],
        ];
    }

    /** @return string[] */
    public static function allPermissions(): array
    {
        $all = [];
        foreach (self::matrix() as $perms) {
            $all = array_merge($all, $perms);
        }
        $all[] = self::AUDIT_CONFIDENTIAL;

        return array_values(array_unique($all));
    }
}
