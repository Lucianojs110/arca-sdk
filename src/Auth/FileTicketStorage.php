<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Webso\Arca\Contracts\TicketStorageInterface;

final readonly class FileTicketStorage implements TicketStorageInterface
{
    private string $directory;

    public function __construct(string $directory)
    {
        if (trim($directory) === '') {
            throw new InvalidArgumentException(
                'Debe indicar el directorio de almacenamiento de tickets.'
            );
        }

        $this->directory = $directory;

        $this->ensureDirectory();
    }

    // ==========================================
    // OBTENER TICKET
    // ==========================================

    public function get(string $key): ?AccessTicket
    {
        $path = $this->ticketPath($key);

        clearstatcache(true, $path);

        if (!is_file($path)) {
            return null;
        }

        $content = @file_get_contents($path);

        if ($content === false) {
            throw new RuntimeException(
                'No se pudo leer el ticket de acceso.'
            );
        }

        try {
            $data = json_decode(
                $content,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($data)) {
                return null;
            }

            foreach (
                [
                    'token',
                    'sign',
                    'generation_time',
                    'expiration_time',
                ] as $field
            ) {
                if (
                    !isset($data[$field])
                    || !is_string($data[$field])
                    || trim($data[$field]) === ''
                ) {
                    return null;
                }
            }

            return new AccessTicket(
                token: $data['token'],
                sign: $data['sign'],
                generationTime: new DateTimeImmutable(
                    $data['generation_time']
                ),
                expirationTime: new DateTimeImmutable(
                    $data['expiration_time']
                ),
            );
        } catch (Throwable) {
            return null;
        }
    }

    // ==========================================
    // GUARDAR TICKET
    // ==========================================

    public function put(
        string $key,
        AccessTicket $ticket
    ): void {

        $path = $this->ticketPath($key);

        $content = json_encode(
            [
                'token' => $ticket->token(),
                'sign' => $ticket->sign(),

                'generation_time' => $ticket
                    ->generationTime
                    ->format(DATE_ATOM),

                'expiration_time' => $ticket
                    ->expirationTime
                    ->format(DATE_ATOM),
            ],
            JSON_PRETTY_PRINT
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR
        );

        $temporaryPath = $path
            . '.'
            . bin2hex(random_bytes(16))
            . '.tmp';

        $handle = @fopen($temporaryPath, 'xb');

        if ($handle === false) {
            throw new RuntimeException(
                'No se pudo crear el archivo temporal del ticket.'
            );
        }

        try {
            $this->restrictPermissions($temporaryPath);

            $length = strlen($content);
            $written = 0;

            while ($written < $length) {
                $bytes = fwrite(
                    $handle,
                    substr($content, $written)
                );

                if ($bytes === false || $bytes === 0) {
                    throw new RuntimeException(
                        'No se pudo escribir el ticket de acceso.'
                    );
                }

                $written += $bytes;
            }

            if (!fflush($handle)) {
                throw new RuntimeException(
                    'No se pudo finalizar la escritura del ticket.'
                );
            }

            fclose($handle);

            $handle = null;

            if (!@rename($temporaryPath, $path)) {
                throw new RuntimeException(
                    'No se pudo guardar el ticket de acceso.'
                );
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }

            if (is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    // ==========================================
    // ELIMINAR TICKET
    // ==========================================

    public function delete(string $key): void
    {
        $path = $this->ticketPath($key);

        clearstatcache(true, $path);

        if (!is_file($path)) {
            return;
        }

        if (!@unlink($path)) {
            throw new RuntimeException(
                'No se pudo eliminar el ticket de acceso.'
            );
        }
    }

    // ==========================================
    // BLOQUEO CONCURRENTE
    // ==========================================

    public function synchronized(
        string $key,
        Closure $callback
    ): AccessTicket {

        $path = $this->lockPath($key);

        $handle = @fopen($path, 'c+b');

        if ($handle === false) {
            throw new RuntimeException(
                'No se pudo abrir el archivo de bloqueo.'
            );
        }

        try {
            $this->restrictPermissions($path);

            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException(
                    'No se pudo obtener el bloqueo del ticket.'
                );
            }

            $ticket = $callback();

            if (!$ticket instanceof AccessTicket) {
                throw new RuntimeException(
                    'La operación debe devolver un ticket de acceso.'
                );
            }

            return $ticket;
        } finally {
            flock($handle, LOCK_UN);

            fclose($handle);
        }
    }

    // ==========================================
    // PREPARAR DIRECTORIO
    // ==========================================

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory)) {
            if (
                !@mkdir($this->directory, 0700, true)
                && !is_dir($this->directory)
            ) {
                throw new RuntimeException(
                    'No se pudo crear el directorio de tickets.'
                );
            }
        }

        if (
            !is_readable($this->directory)
            || !is_writable($this->directory)
        ) {
            throw new RuntimeException(
                'El directorio de tickets no tiene permisos suficientes.'
            );
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            $permissions = fileperms($this->directory);

            if (
                $permissions === false
                || ($permissions & 0077) !== 0
            ) {
                throw new RuntimeException(
                    'El directorio de tickets debe tener permisos privados.'
                );
            }
        }
    }

    // ==========================================
    // RESTRINGIR PERMISOS
    // ==========================================

    private function restrictPermissions(string $path): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }

        if (!@chmod($path, 0600)) {
            throw new RuntimeException(
                'No se pudieron establecer permisos privados.'
            );
        }
    }

    // ==========================================
    // RUTA DEL TICKET
    // ==========================================

    private function ticketPath(string $key): string
    {
        return $this->buildPath($key, 'json');
    }

    // ==========================================
    // RUTA DEL BLOQUEO
    // ==========================================

    private function lockPath(string $key): string
    {
        return $this->buildPath($key, 'lock');
    }

    // ==========================================
    // CONSTRUIR RUTA SEGURA
    // ==========================================

    private function buildPath(
        string $key,
        string $extension
    ): string {

        if (!preg_match('/\A[a-f0-9]{64}\z/', $key)) {
            throw new InvalidArgumentException(
                'La clave de almacenamiento debe ser un hash SHA-256.'
            );
        }

        return rtrim($this->directory, '/\\')
            . DIRECTORY_SEPARATOR
            . $key
            . '.'
            . $extension;
    }
}
