<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\Motorista;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (empty($data['password'])) {
            $data['password'] = Hash::make(Str::random(32));
        }

        if (empty($data['email'])) {
            $slug = Str::slug((string) ($data['name'] ?? 'motorista'), '_');
            $data['email'] = "motorista_{$slug}_".Str::lower(Str::random(6)).'@sin-correo.local';
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $roles = $this->data['roles'] ?? [];

        if (! empty($roles)) {
            $this->record->syncRoles($roles);
        }

        $esMotorista = in_array('motorista', $roles, true);

        if ($esMotorista) {
            Motorista::firstOrCreate(
                ['user_id' => $this->record->id],
                [
                    'nombre' => $this->record->name,
                    'correo' => null,
                    'activo' => true,
                ]
            );
        }

        if (! $esMotorista && ! $this->record->username && $this->record->email) {
            $this->record->username = str($this->record->email)->before('@')->value();
            $this->record->save();
        }
    }
}
