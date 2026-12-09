<?php

namespace App\Filament\Resources\AsignacionCombustibleLoteResource\Pages;

use App\Domain\Solicitudes\Enums\EstadoLoteEnum;
use App\Domain\Solicitudes\Services\Lotes\LoteCombustibleService;
use App\Filament\Resources\AsignacionCombustibleLoteResource;
use App\Filament\Resources\AsignacionCombustibleLoteResource\RelationManagers\DetallesRelationManager;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditAsignacionCombustibleLote extends EditRecord
{
    protected static string $resource = AsignacionCombustibleLoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
            Actions\Action::make('finalizar')
                ->label('Finalizar Lote')
                ->icon('heroicon-o-lock-closed')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Finalizar lote')
                ->modalDescription(function ($record): string {
                    $resumen = app(LoteCombustibleService::class)
                        ->resumenParaFinalizar($record->id);

                    if ($resumen['aprobadas_count'] === 0) {
                        $codigos = implode(', ', $resumen['excluidas_codigos']);

                        return $codigos !== ''
                            ? "Ninguna de las solicitudes en este lote está aprobada aún por Jefatura ({$codigos})."
                            : 'No hay vehículos aprobados listos para finalizar en este lote.';
                    }

                    if (! empty($resumen['excluidas_codigos'])) {
                        $codigos = implode(', ', $resumen['excluidas_codigos']);

                        return "Se finalizará el lote con {$resumen['aprobadas_count']} vehículo(s) aprobado(s). "
                            ."Se excluirán por no estar aprobadas aún: {$codigos}.";
                    }

                    return "Se finalizará el lote con {$resumen['aprobadas_count']} vehículo(s) aprobado(s). Una vez finalizado, no se podrán realizar cambios en los vehículos.";
                })
                ->action(function ($record) {
                    try {
                        $lote = app(LoteCombustibleService::class)
                            ->finalizarLote($record->id, auth()->id());

                        $excluidas = (array) $lote->getAttribute('excluidas_al_finalizar');
                        Notification::make()
                            ->title('Lote finalizado')
                            ->body(! empty($excluidas)
                                ? 'Se excluyeron por no estar aprobadas: '.implode(', ', $excluidas).'.'
                                : 'Ya puedes iniciar la asignación de contratos y series.')
                            ->success()
                            ->send();
                    } catch (\DomainException $e) {
                        Notification::make()
                            ->title('Error al finalizar')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    return redirect($this->getResource()::getUrl('view', ['record' => $record]));
                })
                ->visible(fn ($record) => $record->estado === EstadoLoteEnum::BORRADOR),

            // NUEVO: Accion para asignar monto a los lotes de combustible
            Actions\Action::make('iniciarAsignacion')
                ->label('Iniciar Asignación')
                ->icon('heroicon-o-play')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Iniciar asignación operativa')
                ->modalDescription('El lote pasará a estado EN PROCESO y el operativo podrá registrar series, contratos y cargas.')
                ->action(function ($record) {

                    app(LoteCombustibleService::class)
                        ->iniciarAsignacion($record->id, auth()->id());

                    return redirect(
                        $this->getResource()::getUrl('view', ['record' => $record])
                    );
                })
                ->visible(
                    fn ($record) => $record->estado === EstadoLoteEnum::FINALIZADO
                         && auth()->user()->hasAnyRole(['operativo', 'admin', 'super_admin'])
                ),
        ];
    }

    public function getRelationManagers(): array
    {
        return [
            DetallesRelationManager::class,
        ];
    }
}
