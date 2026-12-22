<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = [
        'teams.review' => 'Review and approve teams',
        'payments.verify' => 'Verify payment receipts',
        'players.review' => 'Review and approve players',
        'players.view_private' => 'View private player data (MyKad, contacts, SPM)',
        'documents.view' => 'View private documents (certificates, receipts)',
        'squads.manage' => 'Approve and lock squads',
        'cards.manage' => 'Manage player cards and QR credentials',
        'checkin.scan' => 'Scan player cards and record attendance',
        'attendance.manage' => 'Reverse attendance and manual check-in',
        'matches.manage' => 'Manage groups, fixtures and matches',
        'results.record' => 'Record match events and results',
        'results.approve' => 'Approve and publish results',
        'discipline.manage' => 'Manage disciplinary records',
        'announcements.manage' => 'Publish announcements',
        'reports.export' => 'Export redacted reports',
        'reports.export_private' => 'Export reports containing personal data',
        'schools.manage' => 'Manage the school master list',
        'settings.manage' => 'Configure tournament settings and windows',
        'users.manage' => 'Manage staff accounts and roles',
        'audit.view' => 'View audit logs',
        'integrations.manage' => 'Manage Google integrations and sync jobs',
        'security.manage' => 'Manage security settings',
        'backups.manage' => 'Manage backups and retention',
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $name => $label) {
            Permission::updateOrCreate(['name' => $name], ['label' => $label]);
        }
        $roles = [
            'SUPER_ADMIN' => ['Super Admin', array_keys(self::PERMISSIONS)],
            'ADMIN' => ['Admin', ['teams.review', 'payments.verify', 'players.review', 'players.view_private', 'documents.view', 'squads.manage',
                'cards.manage', 'checkin.scan', 'attendance.manage', 'matches.manage', 'results.record', 'results.approve', 'discipline.manage',
                'announcements.manage', 'reports.export', 'reports.export_private', 'schools.manage', 'audit.view', 'integrations.manage']],
            'MARSHAL' => ['Marshal', ['checkin.scan', 'results.record']],
            'CAPTAIN' => ['Captain', []],
        ];
        foreach ($roles as $name => [$label, $perms]) {
            $role = Role::updateOrCreate(['name' => $name], ['label' => $label]);
            $role->permissions()->sync(Permission::whereIn('name', $perms)->pluck('id'));
        }
    }
}
