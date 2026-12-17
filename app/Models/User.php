<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    /**
     * Allowlist de atribuições em massa. Colunas de escalonamento de privilégio
     * (role, permissions, status, is_demo) ficam de fora de propósito: só são
     * gravadas por caminhos administrativos confiáveis via forceCreate/forceFill
     * (ver App\Services\Team\TeamService), nunca a partir de input do usuário.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'avatar',
        'admin_prefs',
        'last_login_at',
        'email_verified_at',
    ];

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'status' => ActiveStatus::class,
            'permissions' => 'array',
            'admin_prefs' => 'array',
            'last_login_at' => 'datetime',
        ];
    }
}
