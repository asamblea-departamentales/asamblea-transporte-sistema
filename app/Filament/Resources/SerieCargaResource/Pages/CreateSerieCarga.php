<?php

namespace App\Filament\Resources\SerieCargaResource\Pages;

use App\Filament\Resources\SerieCargaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSerieCarga extends CreateRecord
{
    protected static string $resource = SerieCargaResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (empty($data['correlativo_actual']) && isset($data['correlativo_inicio'])) {
            $data['correlativo_actual'] = $data['correlativo_inicio'];
        }

        return $data;
    }
}
