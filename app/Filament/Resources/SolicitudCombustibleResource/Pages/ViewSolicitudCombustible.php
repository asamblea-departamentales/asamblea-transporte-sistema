<?php

namespace App\Filament\Resources\SolicitudCombustibleResource\Pages;

use App\Domain\Solicitudes\Enums\AccionBitacoraEnum;
use App\Domain\Solicitudes\Enums\EstadoSolicitudEnum;
use App\Domain\Solicitudes\Services\SolicitudCombustibleService;
use App\Domain\Solicitudes\Services\SolicitudEmailDispatchService;
use App\Filament\Resources\SolicitudCombustibleResource;
use App\Models\SolicitudCombustible;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Log;

class ViewSolicitudCombustible extends ViewRecord
{
    protected static string $resource = SolicitudCombustibleResource::class;

    protected function afterFill(): void
    {
        app(SolicitudCombustibleService::class)
            ->registrarEvento(
                $this->record,
                AccionBitacoraEnum::VER->value,
                auth()->id()
            );
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('enviar_liquidador')
                ->label(fn (SolicitudCombustible $record) => $record->yaEnviadaALiquidador() ? 'Enviada a liquidador' : 'Enviar a liquidador')
                ->color(fn (SolicitudCombustible $record) => $record->yaEnviadaALiquidador() ? 'gray' : 'primary')
                ->icon(fn (SolicitudCombustible $record) => $record->yaEnviadaALiquidador() ? 'heroicon-o-check-circle' : 'heroicon-o-arrow-right')
                ->requiresConfirmation(fn (SolicitudCombustible $record) => $record->tieneComprobantes())
                ->modalHeading('Enviar a liquidador')
                ->modalDescription('La solicitud será enviada para proceso de liquidación. Esta acción solo puede realizarse una vez.')
                ->disabled(fn (SolicitudCombustible $record) => $record->yaEnviadaALiquidador() || $record->estaEnLoteActivo())
                ->tooltip(fn (SolicitudCombustible $record) => $record->yaEnviadaALiquidador()
                    ? 'Esta solicitud ya fue enviada al liquidador y no se puede volver a enviar.'
                    : ($record->estaEnLoteActivo()
                        ? 'Esta solicitud está siendo procesada en un Lote de combustible activo.'
                        : (! $record->tieneComprobantes()
                            ? 'Debes adjuntar al menos un comprobante antes de enviar a liquidar.'
                            : 'Enviar documentación al liquidador (solo una vez).'))
                )
                ->action(function (SolicitudCombustible $record, Actions\StaticAction $action) {
                    try {
                        app(SolicitudCombustibleService::class)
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
                ->visible(fn (SolicitudCombustible $record) => auth()->user()?->hasAnyRole(['jefe', 'admin', 'ti', 'super_admin', 'operativo']) &&
                    in_array($record->estado, [
                        EstadoSolicitudEnum::APROBADA,
                        EstadoSolicitudEnum::COMPLETADA,
                        EstadoSolicitudEnum::ASIGNADA,
                    ], true)
                ),

            Actions\Action::make('observacion')
                ->label('Observación')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->color('gray')
                ->modalHeading('Agregar Observación')
                ->modalSubmitActionLabel('Guardar Observación')
                ->form([
                    Forms\Components\Textarea::make('observaciones')
                        ->label('Observación')
                        ->rows(4)
                        ->required()
                        ->maxLength(2000),
                ])
                ->disabled(fn (SolicitudCombustible $record) => $record->estaEnLoteActivo())
                ->tooltip(fn (SolicitudCombustible $record) => $record->estaEnLoteActivo()
                    ? 'Esta solicitud está siendo procesada en un Lote de combustible activo'
                    : false
                )
                ->action(function (SolicitudCombustible $record, array $data, Actions\StaticAction $action) {
                    try {
                        app(SolicitudCombustibleService::class)
                            ->observar($record, auth()->id(), $data['observaciones']);

                        Notification::make()
                            ->title('Observación registrada')
                            ->success()
                            ->send();
                    } catch (\DomainException $e) {
                        Notification::make()
                            ->title('Error al registrar observación')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                })
                ->visible(fn (SolicitudCombustible $record) => auth()->user()->hasAnyRole(['jefe', 'admin', 'ti', 'super_admin']) &&
                    in_array($record->estado, [EstadoSolicitudEnum::PENDIENTE, EstadoSolicitudEnum::EN_REVISION], true)
                ),

            Actions\Action::make('documento_oficial')
                ->button()
                ->size('lg')
                ->label('Documento Oficial')
                ->color('success')
                ->icon('heroicon-o-printer')
                ->url(fn (SolicitudCombustible $record) => route(
                    'reportes.solicitud-autorizacion.pdf',
                    $record->solicitud_transporte_id
                        ? [$record->solicitud_transporte_id, $record->id]
                        : [0, $record->id]
                ))
                ->openUrlInNewTab(),
        ];
    }

    protected function canCreate(): bool
    {
        return false;
    }

    private function sendAprobadoEmail(SolicitudCombustible $solicitud): void
    {
        try {
            app(SolicitudEmailDispatchService::class)->toSolicitante(
                $solicitud, 'combustible', 'solicitud_aprobada'
            );
        } catch (\Exception $e) {
            Log::error('Error enviando correo de aprobación', ['error' => $e->getMessage()]);
        }
    }

    private function sendRechazadoEmail(SolicitudCombustible $solicitud): void
    {
        try {
            app(SolicitudEmailDispatchService::class)->toSolicitante(
                $solicitud, 'combustible', 'solicitud_rechazada'
            );
        } catch (\Exception $e) {
            Log::error('Error enviando correo de rechazo', ['error' => $e->getMessage()]);
        }
    }
}
