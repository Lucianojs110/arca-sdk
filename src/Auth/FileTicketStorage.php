<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use Closure;
use DateTimeImmutable;
use JsonException;
use Random\RandomException;
use Webso\Arca\Contracts\TicketStorageInterface;
use Webso\Arca\Exceptions\AuthenticationException;
use Webso\Arca\Exceptions\StorageException;
use Webso\Arca\Exceptions\ValidationException;

final readonly class FileTicketStorage implements TicketStorageInterface
{
    private string $directory;

    public function __construct(string $directory)
    {
        if (trim($directory) === '') {
            throw new ValidationException(
                'Debe indicar el directorio de almacenamiento de tickets.',
                ValidationException::INVALID_CONFIGURATION,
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
            throw new StorageException(
                'No se pudo leer el ticket de acceso.',
                StorageException::READ_FAILED,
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
                generationTime: $this->parseDate(
                    $data['generation_time']
                ),
                expirationTime: $this->parseDate(
                    $data['expiration_time']
                ),
            );
        } catch (JsonException | AuthenticationException) {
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

        try {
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
        } catch (JsonException $exception) {
            throw new StorageException(
                'No se pudo serializar el ticket de acceso.',
                StorageException::SERIALIZATION_FAILED,
                $exception,
            );
        }

        try {
            $temporaryPath = $path
                . '.'
                . bin2hex(random_bytes(16))
                . '.tmp';
        } catch (RandomException $exception) {
            throw new StorageException(
                'No se pudo generar el nombre del archivo temporal.',
                StorageException::TEMPORARY_FILE_FAILED,
                $exception,
            );
        }

        $handle = @fopen($temporaryPath, 'xb');

        if ($handle === false) {
            throw new StorageException(
                'No se pudo crear el archivo temporal del ticket.',
                StorageException::TEMPORARY_FILE_FAILED,
            );
        }

        try {
            $this->restrictPermissions($temporaryPath);

            $length = strlen($content);

            $written = 0;

            while ($written < $length) {
                $bytes = @fwrite(
                    $handle,
                    substr($content, $written)
                );

                if ($bytes === false || $bytes === 0) {
                    throw new StorageException(
                        'No se pudo escribir el ticket de acceso.',
                        StorageException::WRITE_FAILED,
                    );
                }

                $written += $bytes;
            }

            if (!@fflush($handle)) {
                throw new StorageException(
                    'No se pudo finalizar la escritura del ticket.',
                    StorageException::WRITE_FAILED,
                );
            }

            $closed = fclose($handle);

            $handle = null;

            if (!$closed) {
                throw new StorageException(
                    'No se pudo cerrar el archivo del ticket.',
                    StorageException::WRITE_FAILED,
                );
            }

            if (!@rename($temporaryPath, $path)) {
                throw new StorageException(
                    'No se pudo guardar el ticket de acceso.',
                    StorageException::WRITE_FAILED,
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
            throw new StorageException(
                'No se pudo eliminar el ticket de acceso.',
                StorageException::DELETE_FAILED,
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
            throw new StorageException(
                'No se pudo abrir el archivo de bloqueo.',
                StorageException::LOCK_FAILED,
            );
        }

        $locked = false;

        try {
            $this->restrictPermissions($path);

            if (!@flock($handle, LOCK_EX)) {
                throw new StorageException(
                    'No se pudo obtener el bloqueo del ticket.',
                    StorageException::LOCK_FAILED,
                );
            }

            $locked = true;

            $ticket = $callback();

            if (!$ticket instanceof AccessTicket) {
                throw new StorageException(
                    'La operación debe devolver un ticket de acceso.',
                    StorageException::INVALID_CALLBACK_RESULT,
                );
            }

            return $ticket;
        } finally {
            if ($locked) {
                @flock($handle, LOCK_UN);
            }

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
                throw new StorageException(
                    'No se pudo crear el directorio de tickets.',
                    StorageException::DIRECTORY_CREATION_FAILED,
                );
            }
        }

        if (
            !is_readable($this->directory)
            || !is_writable($this->directory)
        ) {
            throw new StorageException(
                'El directorio de tickets no tiene permisos suficientes.',
                StorageException::INVALID_PERMISSIONS,
            );
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            $permissions = @fileperms($this->directory);

            if (
                $permissions === false
                || ($permissions & 0077) !== 0
                || !is_executable($this->directory)
            ) {
                throw new StorageException(
                    'El directorio de tickets debe tener permisos privados '
                        . 'y permitir el acceso a sus archivos.',
                    StorageException::INVALID_PERMISSIONS,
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
            throw new StorageException(
                'No se pudieron establecer permisos privados.',
                StorageException::INVALID_PERMISSIONS,
            );
        }
    }

    // ==========================================
    // PROCESAR FECHAS DEL TICKET
    // ==========================================

    private function parseDate(string $value): DateTimeImmutable
    {
        if (
            !preg_match(
                '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}'
                    . '(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})\z/',
                $value
            )
        ) {
            throw new AuthenticationException(
                'El ticket almacenado contiene una fecha inválida.',
                AuthenticationException::INVALID_ACCESS_TICKET,
            );
        }

        try {
            $date = new DateTimeImmutable($value);
        } catch (\Exception $exception) {
            throw new AuthenticationException(
                'No se pudo interpretar la fecha del ticket almacenado.',
                AuthenticationException::INVALID_ACCESS_TICKET,
                $exception,
            );
        }

        $errors = DateTimeImmutable::getLastErrors();

        if (
            $errors !== false
            && (
                $errors['warning_count'] > 0
                || $errors['error_count'] > 0
            )
        ) {
            throw new AuthenticationException(
                'El ticket almacenado contiene una fecha inválida.',
                AuthenticationException::INVALID_ACCESS_TICKET,
            );
        }

        return $date;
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
            throw new ValidationException(
                'La clave de almacenamiento debe ser un hash SHA-256.',
                ValidationException::INVALID_FIELD,
            );
        }

        return rtrim($this->directory, '/\\')
            . DIRECTORY_SEPARATOR
            . $key
            . '.'
            . $extension;
    }
}
