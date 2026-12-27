<?php

use App\Models\{TypeAutorisation, User};
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Trois profils : les comptes des profils retirés sont reclassés, puis ces profils supprimés. */
return new class extends Migration
{
    public function up(): void
    {
        // Lecture seule pour le consultant ; les autres saisissaient déjà
        foreach (['chef_division' => 'agent_saisie', 'agent_archives' => 'agent_saisie', 'consultant' => 'directeur'] as $ancien => $nouveau) {
            if (! $role = Role::where('name', $ancien)->first()) {
                continue;
            }
            Role::findOrCreate($nouveau);
            foreach (User::role($ancien)->get() as $u) {
                // Un agent d’archives sans type voyait tout : il garde cette portée
                if ($ancien === 'agent_archives' && ! $u->types()->exists()) {
                    $u->types()->sync(TypeAutorisation::pluck('id')->all());
                }
                $u->syncRoles([$nouveau]);
            }
            $role->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};
