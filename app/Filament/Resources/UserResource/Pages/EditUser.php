<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\Motorista;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function afterSave(): void
    {
        $roles = $this->data['roles'] ?? [];
        $this->record->syncRoles($roles);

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

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
