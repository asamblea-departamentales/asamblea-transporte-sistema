<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Domain\Solicitudes\Enums\NivelPrioridadEnum;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPushSubscriptions, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'unidad_solicitante_id',
        'activo',
        'departamental_id',
        'debe_cambiar_password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
            'debe_cambiar_password' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (User $user): void {
            if ($user->wasChanged('activo') && ! $user->activo) {
                $user->tokens()->delete();
            }
        });
    }

    /**
     * Determina si el usuario tiene rol de contingencia super administrador.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasAnyNormalizedRole([
            'super_admin',
            'superadmin',
            'super-admin',
        ]);
    }

    /**
     * Control de acceso a Filament.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if (request()->routeIs('filament.admin.auth.logout')) {
            return true;
        }

        if (! $this->activo) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->hasAnyNormalizedRole([
            'admin',
            'operativo',
            'liquidador',
            'ti',
        ]);
    }

    /**
     * Indica si el rol del usuario habilita siempre los 3 tipos de solicitudes.
     */
    public function tieneAccesoTresSolicitudes(): bool
    {
        return $this->hasAnyNormalizedRole([
            'propietario_vehiculo',
            'bancada',
        ]);
    }

    /**
     * Indica si el usuario pertenece al rol bancada (puede indicar "Solicitada para").
     */
    public function puedeIndicarSolicitadaPara(): bool
    {
        return $this->hasAnyNormalizedRole([
            'bancada',
        ]);
    }

    /**
     * Compara los roles del usuario sin distinguir mayúsculas/minúsculas ni espacios.
     *
     * @param  list<string>  $allowedRoles
     */
    private function hasAnyNormalizedRole(array $allowedRoles): bool
    {
        $normalizedAllowed = array_map(
            static fn (string $role): string => strtolower(trim($role)),
            $allowedRoles
        );

        return $this->getRoleNames()
            ->map(static fn (string $role): string => strtolower(trim($role)))
            ->contains(static fn (string $role): bool => in_array($role, $normalizedAllowed, true));
    }

    // Relaciones
    public function unidadSolicitante()
    {
        return $this->belongsTo(UnidadSolicitante::class, 'unidad_solicitante_id');
    }

    public function departamental()
    {
        return $this->belongsTo(Departamental::class, 'departamental_id');
    }

    // Relacion para motorista
    public function motorista()
    {
        return $this->hasOne(Motorista::class);
    }

    // Relaciones con solicitudes
    public function solicitudesTransporte()
    {
        return $this->hasMany(SolicitudTransporte::class, 'solicitante_id');
    }

    public function solicitudesCombustible()
    {
        return $this->hasMany(SolicitudCombustible::class, 'solicitante_id');
    }

    public function solicitudesMantenimiento()
    {
        return $this->hasMany(SolicitudMantenimiento::class, 'solicitante_id');
    }

    // Relacion con grupo de prioridades
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    // -------------------------------------------------------
    // Helpers para lo de prioridades
    // -------------------------------------------------------
    public function getPriorityLabel(): string
    {
        return $this->grupo?->label() ?? 'Baja';
    }

    public function getPriorityColor(): string
    {
        return $this->grupo?->color() ?? 'gray';
    }

    public function getPriorityOrder(): int
    {
        return $this->grupo?->orden ?? 999;
    }

    public function getPriorityEnum()
    {
        return $this->grupo?->nivelEnum() ?? NivelPrioridadEnum::BAJA;
    }
}
