<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ModuleAccess
{
    public const MODULES = [
        'dashboard' => 'Dashboard',
        'maintenance_complaints' => 'Maintenance Complaints',
        'neighbourhood_complaint' => 'Homeowner Complaints',
        'job_order' => 'Job Order',
        'inventory' => 'Inventory',
        'reports' => 'Reports',
        'monthly_fee' => 'Homeowners Fee',
        'user_management' => 'User Management',
        'announcements' => 'Announcements',
        'lost_and_found' => 'Lost & Found',
        'building_management' => 'Building Management',
        'homeowner_account' => 'Homeowner Account',
        'forms' => 'Request Forms',
    ];

    public const ROUTES = [
        'dashboard' => 'dashboard',
        'maintenance_complaints' => 'complaints.index',
        'neighbourhood_complaint' => 'neighbourhood-complaints.index',
        'job_order' => 'jobs.index',
        'inventory' => 'inventory.index',
        'reports' => 'reports.index',
        'monthly_fee' => 'monthly-fees.index',
        'user_management' => 'users.index',
        'announcements' => 'announcements.index',
        'lost_and_found' => 'lost-and-found.index',
        'building_management' => 'buildings.index',
        'homeowner_account' => 'homeowner-account.index',
        'forms' => 'forms.index',
    ];

    private const DEFAULTS = [
        'admin' => ['dashboard', 'maintenance_complaints', 'neighbourhood_complaint', 'job_order', 'inventory', 'reports', 'monthly_fee', 'user_management', 'announcements', 'lost_and_found', 'building_management', 'homeowner_account', 'forms'],
        'president' => ['dashboard', 'maintenance_complaints', 'neighbourhood_complaint', 'monthly_fee', 'user_management', 'announcements', 'lost_and_found'],
        'homeowner' => ['dashboard', 'maintenance_complaints', 'neighbourhood_complaint', 'monthly_fee', 'announcements', 'lost_and_found', 'homeowner_account', 'forms'],
        'maintenance' => ['job_order'],
        'inventory' => ['inventory', 'reports'],
    ];

    public static function keys(): array
    {
        return array_keys(self::MODULES);
    }

    public static function defaultsFor(string $role): array
    {
        $enabled = self::DEFAULTS[$role] ?? [];

        return self::enforceFor($role, array_replace(array_fill_keys(self::keys(), false), array_fill_keys($enabled, true)));
    }

    public static function requiredFor(string $role): array
    {
        return match ($role) {
            'admin' => array_fill_keys(self::keys(), true),
            'president' => [
                'dashboard' => true,
                'maintenance_complaints' => true,
                'neighbourhood_complaint' => true,
                'monthly_fee' => true,
                'user_management' => true,
                'announcements' => true,
                'lost_and_found' => true,
            ],
            'homeowner' => ['dashboard' => true, 'forms' => true],
            'inventory' => ['inventory' => true, 'reports' => true],
            default => [],
        };
    }

    public static function enforceFor(string $role, array $values): array
    {
        $values = array_replace($values, self::requiredFor($role));

        // Presidents can view maintenance complaints and manage homeowner
        // complaints. Other operational modules remain admin-only.
        if ($role === 'president') {
            foreach (self::keys() as $module) {
                $values[$module] = in_array($module, [
                    'dashboard', 'maintenance_complaints', 'neighbourhood_complaint', 'monthly_fee', 'user_management', 'announcements', 'lost_and_found',
                ], true);
            }
        }

        return $values;
    }

    public static function ensureFor(User $user): object
    {
        $access = DB::table('user_access')->where('user_id', $user->id)->first();
        if ($access) {
            return (object) self::enforceFor($user->role, (array) $access);
        }

        DB::table('user_access')->insert([
            'user_id' => $user->id,
            ...self::defaultsFor($user->role),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('user_access')->where('user_id', $user->id)->first();
    }

    public static function firstRoute(User $user): string
    {
        $access = self::ensureFor($user);
        foreach (self::ROUTES as $module => $route) {
            if ($access->{$module}) {
                return $route;
            }
        }

        return 'no-access';
    }
}
