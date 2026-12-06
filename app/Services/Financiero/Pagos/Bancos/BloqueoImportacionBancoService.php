<?php

namespace App\Services\Financiero\Pagos\Bancos;

use Closure;
use Illuminate\Database\LostConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class BloqueoImportacionBancoService
{
    public function ejecutar(
        int $sedeId,
        Closure $accion
    ): mixed {
        $conexion = DB::connection();

        $nombre = 'rembrandt:banco:'
            . substr(
                hash('sha256', $conexion->getDatabaseName()),
                0,
                24
            )
            . ':' . $sedeId;

        $pdo = $conexion->getPdo();

        /*
        |--------------------------------------------------------------------------
        | Adquirir bloqueo sobre la conexión original
        |--------------------------------------------------------------------------
        */

        $consulta = $pdo->prepare(
            'SELECT GET_LOCK(?, 0)'
        );

        $consulta->execute([$nombre]);

        $adquirido = (int) $consulta->fetchColumn();

        $consulta->closeCursor();

        if ($adquirido !== 1) {
            throw ValidationException::withMessages([
                'importacion' =>
                    'Existe una operación bancaria en ejecución '
                    . 'para esta sede. Intente nuevamente '
                    . 'cuando haya finalizado.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Impedir reconexiones durante la operación protegida
        |--------------------------------------------------------------------------
        */

        $conexion->setReconnector(function ($connection) {
            throw new LostConnectionException(
                'Se perdió la conexión durante una operación '
                . 'bancaria protegida.'
            );
        });

        try {
            return $accion();

        } finally {
            /*
            |--------------------------------------------------------------------------
            | Liberar bloqueo desde la conexión original
            |--------------------------------------------------------------------------
            */

            try {
                $consulta = $pdo->prepare(
                    'SELECT RELEASE_LOCK(?)'
                );

                $consulta->execute([$nombre]);

                $consulta->closeCursor();

            } catch (Throwable $e) {
                report($e);
            } finally {
                /*
                |--------------------------------------------------------------------------
                | Restaurar reconexión habitual de Laravel
                |--------------------------------------------------------------------------
                */

                $conexion->setReconnector(
                    function ($connection) {
                        $connection->setPdo(
                            DB::reconnect(
                                $connection->getNameWithReadWriteType()
                            )->getRawPdo()
                        );
                    }
                );
            }
        }
    }
}