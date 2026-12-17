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
            ->orderByRaw('CASE WHEN role = ? THEN 0 ELSE 1 END', [Role::Admin->value])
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
        $email = mb_strtolower(trim($data['email']));
        $role = Role::from($data['role'] ?? Role::Staff->value);

        if (User::where('email', $email)->exists()) {
            throw DomainException::conflict('Este e-mail já está em uso.');
        }

        $permissions = $role === Role::Admin ? [] : static::sanitizePermissions($data['permissions'] ?? []);

        if ($role === Role::Staff && $permissions === []) {
            throw DomainException::validation('Marque ao menos um módulo para o funcionário.', ['permissions' => 'Marque ao menos um módulo.']);
        }

        // forceCreate: role/status/permissions ficam fora do $fillable de User
        // (proteção contra mass-assignment). Caminho admin confiável, valores já sanitizados.
        $user = User::forceCreate([
            'id' => (string) Str::uuid(),
            'name' => $data['name'],
            'email' => $email,
            'password' => Hash::make(Str::random(24)),
            'role' => $role,
            'status' => 'active',
            'permissions' => $permissions,
        ]);

        static::dispatchResetLink($user);

        return $user;
    }

    public static function updateMember(string $id, array $data, User $actor): User
    {
        $user = static::getMember($id);

        $role = isset($data['role']) ? Role::from($data['role']) : $user->role;
        $email = isset($data['email']) ? mb_strtolower(trim($data['email'])) : $user->email;
        $permissionsProvided = array_key_exists('permissions', $data);
        $permissions = $role === Role::Admin
            ? ($user->role === Role::Admin ? ($user->permissions ?? []) : [])
            : static::sanitizePermissions($data['permissions'] ?? $user->permissions ?? []);

        $staffPermissionsChanged = $role === Role::Staff
            && json_encode($permissions) !== json_encode(static::sanitizePermissions($user->permissions ?? []));
        $accessChanged = $role !== $user->role || $staffPermissionsChanged;

        if ($id === $actor->id && $accessChanged) {
            throw DomainException::businessRule('Você não pode alterar o seu próprio acesso.');
        }

        if ($user->role === Role::Admin && $role !== Role::Admin && static::activeAdminsExcept($id) === 0) {
            throw DomainException::businessRule('O sistema precisa de ao menos um administrador ativo.');
        }

        if ($role === Role::Staff && $permissions === [] && ($permissionsProvided || $role !== $user->role)) {
            throw DomainException::validation('Marque ao menos um módulo para o funcionário.', ['permissions' => 'Marque ao menos um módulo.']);
        }

        if ($email !== $user->email && User::where('email', $email)->where('id', '!=', $id)->exists()) {
            throw DomainException::conflict('Este e-mail já está em uso.');
        }

        // forceFill: role/permissions estão fora do $fillable (proteção mass-assignment).
        $user->forceFill([
            'name' => $data['name'] ?? $user->name,
            'email' => $email,
            'role' => $role,
            'permissions' => $permissions,
        ])->save();

        return $user->fresh();
    }

    public static function setStatus(string $id, string $status, User $actor): User
    {
        $user = static::getMember($id);

        try {
            $target = ActiveStatus::from($status);
        } catch (\ValueError) {
            throw DomainException::validation('Status inválido.');
        }

        if ($target === ActiveStatus::Inactive) {
            if ($id === $actor->id) {
                throw DomainException::businessRule('Você não pode desativar o seu próprio acesso.');
            }
            if ($user->role === Role::Admin && static::activeAdminsExcept($id) === 0) {
                throw DomainException::businessRule('O sistema precisa de ao menos um administrador ativo.');
            }
        }

        // forceFill: status está fora do $fillable (proteção mass-assignment).
        $user->forceFill(['status' => $status])->save();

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

    private static function activeAdminsExcept(string $userId): int
    {
        return User::where('role', Role::Admin->value)
            ->where('status', ActiveStatus::Active->value)
            ->where('id', '!=', $userId)
            ->count();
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
                // "Criar", "editar" e "excluir" só fazem sentido com "ver".
                if (! in_array(PermissionAction::View->value, $filtered, true)) {
                    array_unshift($filtered, PermissionAction::View->value);
                }
                $result[$module] = $filtered;
            }
        }

        return $result;
    }
}
