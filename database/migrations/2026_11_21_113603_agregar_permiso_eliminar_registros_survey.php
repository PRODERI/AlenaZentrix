<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Crea el permiso para eliminar registros de Survey123 y se lo da solo al rol Administrador.
     * No se usa el seeder de permisos para no reescribir lo que ya se ajustó en los demás roles.
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permiso = Permission::query()->firstOrCreate(
            ['name' => 'survey.eliminar', 'guard_name' => 'web'],
            ['description' => 'Eliminar registros de Survey123 con sus fotos', 'category' => 'Auditoría de suspensiones'],
        );

        Role::query()->where('name', 'Administrador')->where('guard_name', 'web')->first()?->givePermissionTo($permiso);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->where('name', 'survey.eliminar')->where('guard_name', 'web')->delete();
    }
};
