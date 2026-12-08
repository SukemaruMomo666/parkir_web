<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Auth\RoleRegistry;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $permIds = [];
        foreach (RoleRegistry::PERMISSIONS as $slug => $meta) {
            $perm = Permission::updateOrCreate(
                ['slug' => $slug],
                [
                    'module' => $meta['module'],
                    'name' => $meta['name'],
                    'description' => $meta['description'],
                ]
            );
            $permIds[$slug] = $perm->id;
        }

        foreach (RoleRegistry::ROLES as $slug => $meta) {
            $role = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $meta['name'],
                    'scope' => $meta['scope'],
                    'description' => $meta['description'],
                    'is_system' => $meta['is_system'],
                ]
            );

            $assignedSlugs = RoleRegistry::permissionsForRole($slug);
            $syncIds = array_values(array_filter(array_map(
                fn (string $permSlug) => $permIds[$permSlug] ?? null,
                $assignedSlugs
            )));

            $role->permissions()->sync($syncIds);
        }
    }
}
