<?php

namespace App\Services\Team;

use App\Enums\ActiveStatus;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Enums\Role;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Services\Email\EmailService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class TeamService
{
    public static function listTeam(): Collection
    {
        return User::whereIn('role', [Role::Admin->value, Role::Staff->value])
            ->orderBy('name')
            ->get();
    }

    public static function getMember(string $id): User
    {
        return User::whereIn('role', [Role::Admin->value, Role::Staff->value])
            ->findOrFail($id);
    }

    public static function createMember(array $data): User
    {
        $email = mb_strtolower($data['email']);

        if (User::where('email', $email)->exists()) {
            throw DomainException::conflict('Já existe um usuário com este e-mail.');
        }

        $permissions = static::sanitizePermissions($data['permissions'] ?? []);

        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => $data['name'],
            'email' => $email,
            'password' => Hash::make(Str::random(24)),
            'role' => Role::Staff,
            'status' => 'active',
            'permissions' => $permissions,
        ]);

        static::dispatchResetLink($user);

        return $user;
    }

    public static function updateMember(string $id, array $data): User
    {
        $user = static::getMember($id);

        $updates = [];

        if (isset($data['name'])) {
            $updates['name'] = $data['name'];
        }

        if (isset($data['permissions'])) {
            $updates['permissions'] = static::sanitizePermissions($data['permissions']);
        }

        $user->update($updates);

        return $user->fresh();
    }

    public static function setStatus(string $id, string $status): User
    {
        $user = static::getMember($id);

        try {
            ActiveStatus::from($status);
        } catch (\ValueError) {
            throw DomainException::validation('Status inválido.');
        }

        $user->update(['status' => $status]);

        return $user->fresh();
    }

    public static function sendResetLink(string $id): void
    {
        $user = static::getMember($id);
        static::dispatchResetLink($user);
    }

    public static function dispatchResetLink(User $user): void
    {
        $token = Password::broker('users')->createToken($user);
        $url = config('app.frontend_url', config('app.url'))
            .'/admin/definir-senha?token='.urlencode($token)
            .'&email='.urlencode($user->email);

        $html = '<p>Olá, <strong>'.htmlspecialchars($user->name).'</strong>!</p>'
            .'<p>Uma conta foi criada para você no painel Guinnu Atacadão. Clique abaixo para definir sua senha:</p>'
            .'<p><a href="'.htmlspecialchars($url).'">Definir senha</a></p>'
            .'<p>Este link expira em 60 minutos.</p>';

        EmailService::sendRaw(
            kind: 'team_invite',
            to: $user->email,
            subject: 'Acesso ao painel — Guinnu Atacadão',
            html: $html,
            relatedId: $user->id,
        );
    }

    private static function sanitizePermissions(array $raw): array
    {
        $validModules = array_map(fn (PermissionModule $m) => $m->value, PermissionModule::cases());
        $validActions = array_map(fn (PermissionAction $a) => $a->value, PermissionAction::cases());

        $result = [];

        foreach ($raw as $module => $actions) {
            if (! in_array($module, $validModules, true)) {
                continue;
            }

            $filtered = array_values(array_filter(
                (array) $actions,
                fn ($a) => in_array($a, $validActions, true)
            ));

            if ($filtered !== []) {
                $result[$module] = $filtered;
            }
        }

        return $result;
    }
}
