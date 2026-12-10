<?php

namespace App\Filament\Resources\SolicitudMantenimientoResource\Pages;

use App\Domain\Solicitudes\Enums\EstadoSolicitudEnum;
use App\Domain\Solicitudes\Services\SolicitudEmailDispatchService;
use App\Domain\Solicitudes\Services\SolicitudMantenimientoService;
use App\Filament\Resources\SolicitudMantenimientoResource;
use App\Models\SolicitudMantenimiento;
use Filament\Actions;
use Filament\Actions\StaticAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Log;

class ViewSolicitudMantenimiento extends ViewRecord
{
    protected static string $resource = SolicitudMantenimientoResource::class;

    protected function getHeaderActions(): array
    {
        return [

            Actions\Action::make('orden_trabajo')
                ->button()
                ->size('lg')
                ->label('Generar Orden de Trabajo')
                ->color('gray')
                ->icon('heroicon-o-document-text')
                ->url(fn (SolicitudMantenimiento $record) => route('reportes.orden-trabajo.pdf', ['solicitud_id' => $record->id]))
                ->openUrlInNewTab()
                ->visible(fn (SolicitudMantenimiento $record) => auth()->check() &&
                    auth()->user()->hasAnyRole(['jefe', 'admin', 'ti', 'super_admin', 'operativo', 'liquidador']) &&
                    $record->vehiculo_id !== null &&
                    in_array($record->estado->value, [
                        EstadoSolicitudEnum::APROBADA->value,
                        EstadoSolicitudEnum::EN_EJECUCION->value,
                        EstadoSolicitudEnum::COMPLETADA->value,
                        EstadoSolicitudEnum::LIQUIDADA->value,
                    ])
                ),

            Actions\Action::make('enviar_liquidador')
                ->button()
                ->size('lg')
                ->label(fn (SolicitudMantenimiento $record) => $record->yaEnviadaALiquidador() ? 'Enviada a liquidador' : 'Enviar a liquidador')
                ->color(fn (SolicitudMantenimiento $record) => $record->yaEnviadaALiquidador() ? 'gray' : 'primary')
                ->icon(fn (SolicitudMantenimiento $record) => $record->yaEnviadaALiquidador() ? 'heroicon-o-check-circle' : 'heroicon-o-arrow-right')
                ->requiresConfirmation(fn (SolicitudMantenimiento $record) => $record->tieneAdjuntos())
                ->modalHeading('Enviar a liquidador')
                ->modalDescription('La solicitud será enviada para proceso de liquidación. Esta acción solo puede realizarse una vez.')
                ->disabled(fn (SolicitudMantenimiento $record) => $record->yaEnviadaALiquidador())
                ->tooltip(fn (SolicitudMantenimiento $record) => $record->yaEnviadaALiquidador()
                    ? 'Esta solicitud ya fue enviada al liquidador y no se puede volver a enviar.'
                    : (! $record->tieneAdjuntos()
                        ? 'Debes adjuntar al menos un archivo antes de enviar a liquidar.'
                        : 'Enviar documentación al liquidador (solo una vez).')
                )
                ->action(function (SolicitudMantenimiento $record, StaticAction $action) {
                    try {
                        app(SolicitudMantenimientoService::class)
                            ->enviarALiquidador($record, auth()->id());

                        Notification::make()
                            ->title('Enviada a liquidador')
                            ->body('La solicitud fue enviada correctamente y ya no podrá volver a enviarse.')
                            ->success()
                            ->send();

                        $this->refreshFormData([]);
                    } catch (\DomainException $e) {
                        Notification::make()
                            ->title('No se puede enviar a liquidar')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                })
                ->visible(fn (SolicitudMantenimiento $record) => auth()->user()?->hasAnyRole(['jefe', 'admin', 'ti', 'super_admin', 'operativo']) &&
                    in_array($record->estado, [
                        EstadoSolicitudEnum::COMPLETADA,
                    ], true)
                ),
        ];
    }

    protected function canCreate(): bool
    {
        return false;
    }

    private function sendAprobadoEmail(SolicitudMantenimiento $solicitud): void
    {
        try {
            app(SolicitudEmailDispatchService::class)->toSolicitante(
                $solicitud, 'mantenimiento', 'solicitud_aprobada'
            );
        } catch (\Exception $e) {
            Log::error('Error enviando correo de aprobación', ['error' => $e->getMessage()]);
        }
    }

    private function sendRechazadoEmail(SolicitudMantenimiento $solicitud): void
    {
        try {
            app(SolicitudEmailDispatchService::class)->toSolicitante(
                $solicitud, 'mantenimiento', 'solicitud_rechazada'
            );
        } catch (\Exception $e) {
            Log::error('Error enviando correo de rechazo', ['error' => $e->getMessage()]);
        }
    }
}
