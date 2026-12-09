<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Permisos del módulo SST y el rol «SST». Se hace aquí y no con el seeder de permisos para no reescribir
     * lo que ya se ajustó a mano en los demás roles: solo se agregan los permisos nuevos.
     */
    public function up(): void
    {
        // En una instalación nueva (sin roles) los crea el seeder de permisos con todo lo demás.
        if (! Role::query()->exists()) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $llenar = Permission::query()->firstOrCreate(
            ['name' => 'sst.preoperacional', 'guard_name' => 'web'],
            ['description' => 'Llenar el preoperacional de motocicleta', 'category' => 'SST'],
        );

        $ver = Permission::query()->firstOrCreate(
            ['name' => 'sst.ver', 'guard_name' => 'web'],
            ['description' => 'Consultar y exportar los preoperacionales', 'category' => 'SST'],
        );

        Role::query()->firstOrCreate(['name' => 'SST', 'guard_name' => 'web'])->givePermissionTo($ver);
        Role::query()->where('name', 'Lector')->where('guard_name', 'web')->first()?->givePermissionTo($llenar);
        Role::query()->where('name', 'Administrador')->where('guard_name', 'web')->first()?->givePermissionTo([$llenar, $ver]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->whereIn('name', ['sst.preoperacional', 'sst.ver'])->where('guard_name', 'web')->delete();
        Role::query()->where('name', 'SST')->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
