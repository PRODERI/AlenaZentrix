<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Permiso para crear contratistas y asignarles los técnicos de Survey123, para Administrador y Coordinador.
     * No se usa el seeder de permisos para no reescribir lo que ya se ajustó a mano en los demás roles.
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permiso = Permission::query()->firstOrCreate(
            ['name' => 'contratistas.asignar', 'guard_name' => 'web'],
            ['description' => 'Crear contratistas y asignarles los técnicos de Survey123', 'category' => 'Auditoría de suspensiones'],
        );

        Role::query()->whereIn('name', ['Administrador', 'Coordinador'])->where('guard_name', 'web')->get()
            ->each(fn (Role $rol) => $rol->givePermissionTo($permiso));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->where('name', 'contratistas.asignar')->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
