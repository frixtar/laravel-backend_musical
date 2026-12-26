<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Database\Seeder;

class RolesYPermisosSeeder extends Seeder
{
    /**
     * Crea los roles y permisos base de la aplicación.
     */
    public function run(): void
    {
        $ver = Permiso::updateOrCreate(
            ['nombre' => Permiso::VER],
            ['descripcion' => 'Puede ver la información'],
        );

        $editar = Permiso::updateOrCreate(
            ['nombre' => Permiso::EDITAR],
            ['descripcion' => 'Puede crear, editar y eliminar información'],
        );

        Rol::updateOrCreate(
            ['nombre' => Rol::ADMINISTRADOR],
            ['descripcion' => 'Administrador del sistema'],
        )->permisos()->sync([$ver->id, $editar->id]);

        Rol::updateOrCreate(
            ['nombre' => Rol::MAESTRO],
            ['descripcion' => 'Maestro de música'],
        )->permisos()->sync([$ver->id]);
    }
}
