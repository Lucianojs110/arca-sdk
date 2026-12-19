<?php

declare(strict_types=1);

namespace Webso\Arca\Contracts;

use Closure;
use Webso\Arca\Auth\AccessTicket;

interface TicketStorageInterface
{
    /**
     * Recuperar un ticket de acceso almacenado.
     *
     * Devuelve null cuando no existe un ticket disponible.
     */
    public function get(string $key): ?AccessTicket;

    /**
     * Guardar o reemplazar un ticket de acceso.
     */
    public function put(
        string $key,
        AccessTicket $ticket
    ): void;

    /**
     * Eliminar un ticket de acceso almacenado.
     */
    public function delete(string $key): void;

    /**
     * Ejecutar una operación bajo un bloqueo exclusivo.
     *
     * Evita que múltiples procesos soliciten simultáneamente
     * un nuevo ticket de acceso para la misma clave.
     */
    public function synchronized(
        string $key,
        Closure $callback
    ): AccessTicket;
}
