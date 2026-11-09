<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class PromoteExistingAdminToSuperAdmin extends Seeder
{
    public function run(): void
    {
        $superAdmins = User::query()->where('role', User::ROLE_SUPER_ADMIN)->get();

        if ($superAdmins->count() === 1) {
            return;
        }

        if ($superAdmins->isNotEmpty()) {
            throw new RuntimeException(
                'More than one Super Admin account exists. No account was changed.'
            );
        }

        $admins = User::query()->where('role', User::ROLE_ADMIN)->orderBy('id')->get();

        if ($admins->count() !== 1) {
            throw new RuntimeException(
                'Expected exactly one existing Admin account. No account was changed; resolve the Admin account count before retrying.'
            );
        }

        $admins->sole()->forceFill(['role' => User::ROLE_SUPER_ADMIN])->save();
    }
}
