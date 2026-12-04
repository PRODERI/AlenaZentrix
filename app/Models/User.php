<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use App\Services\TenantService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

/**
 * Cuenta de acceso al sistema. El nombre visible se obtiene a través de la relación `personal`.
 */
class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use HasPushSubscriptions;
    use HasRoles;
    use HasUuids;
    use Notifiable;

    protected $fillable = [
        'email',
        'personals_id',
        'company_id',
        'is_superadmin',
        'password',
        'estado',
        'servicios_visibles',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'estado' => 'boolean',
        'is_superadmin' => 'boolean',
        'servicios_visibles' => 'array',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (self $model): void {
            if (empty($model->company_id) && ! $model->is_superadmin) {
                $model->company_id = app(TenantService::class)->id();
            }
        });
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(personals::class, 'personals_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    /** Servicios que este auditor puede auditar */
    public function serviciosAuditables(): HasMany
    {
        return $this->hasMany(UsuarioServicioAuditable::class, 'user_id');
    }

    /** Procesos cuyas órdenes puede ver. Vacío = sin restricción por proceso. */
    public function procesosVisibles(): BelongsToMany
    {
        return $this->belongsToMany(Proceso::class, 'proceso_user');
    }

    /**
     * Devuelve el nombre completo del usuario. Si no tiene personal asociado,
     * retorna el email como identificador de respaldo.
     */
    public function fullName(): string
    {
        $personal = $this->personal;

        if (! $personal) {
            return $this->email;
        }

        return $personal->nombres.' '.$personal->apellidos;
    }

    /**
     * Devuelve las iniciales del nombre y apellido para avatares.
     * Retorna '?' si el usuario no tiene personal vinculado.
     */
    public function initials(): string
    {
        $personal = $this->personal;

        if (! $personal) {
            return '?';
        }

        return mb_strtoupper(
            mb_substr($personal->nombres, 0, 1).mb_substr($personal->apellidos, 0, 1)
        );
    }
}
