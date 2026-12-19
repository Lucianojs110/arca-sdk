<?php

declare(strict_types=1);

namespace Webso\Arca\Configuration;

use SensitiveParameter;
use Webso\Arca\Exceptions\ValidationException;

final readonly class ArcaConfig
{
    public string $cuit;

    public function __construct(
        string|int $cuit,
        public string $certificatePath,
        public string $privateKeyPath,
        public bool $production = false,
        #[SensitiveParameter]
        private ?string $privateKeyPassword = null,
        public ?string $storagePath = null,
    ) {
        $this->cuit = $this->normalizeCuit($cuit);

        $this->validate();
    }

    // ==========================================
    // CREAR CONFIGURACIÓN DESDE ARRAY
    // ==========================================

    public static function fromArray(
        #[SensitiveParameter]
        array $config
    ): self {

        $required = [
            'cuit',
            'certificate_path',
            'private_key_path',
            'storage_path',
        ];

        foreach ($required as $key) {
            if (!isset($config[$key])) {
                throw new ValidationException(
                    "Falta el parámetro de configuración: {$key}.",
                    ValidationException::REQUIRED_FIELD,
                );
            }
        }

        if (
            !is_string($config['cuit'])
            && !is_int($config['cuit'])
        ) {
            throw new ValidationException(
                'El CUIT debe ser una cadena o un entero.',
                ValidationException::INVALID_DOCUMENT,
            );
        }

        foreach (
            [
                'certificate_path',
                'private_key_path',
                'storage_path',
            ] as $key
        ) {
            if (!is_string($config[$key])) {
                throw new ValidationException(
                    "El parámetro {$key} debe ser una cadena.",
                    ValidationException::INVALID_CONFIGURATION,
                );
            }
        }

        $production = $config['production'] ?? false;

        if (!is_bool($production)) {
            throw new ValidationException(
                'El parámetro production debe ser booleano.',
                ValidationException::INVALID_CONFIGURATION,
            );
        }

        $password = $config['private_key_password'] ?? null;

        if ($password !== null && !is_string($password)) {
            throw new ValidationException(
                'La contraseña de la clave privada debe ser una cadena.',
                ValidationException::INVALID_CONFIGURATION,
            );
        }

        return new self(
            cuit: $config['cuit'],
            certificatePath: $config['certificate_path'],
            privateKeyPath: $config['private_key_path'],
            production: $production,
            privateKeyPassword: $password,
            storagePath: $config['storage_path'],
        );
    }

    // ==========================================
    // NORMALIZAR CUIT
    // ==========================================

    private function normalizeCuit(string|int $cuit): string
    {
        $cuit = trim((string) $cuit);

        if (preg_match('/\A[0-9]{2}-[0-9]{8}-[0-9]\z/', $cuit)) {
            $cuit = str_replace('-', '', $cuit);
        }

        if (!preg_match('/\A[0-9]{11}\z/', $cuit)) {
            throw new ValidationException(
                'El CUIT debe contener 11 dígitos.',
                ValidationException::INVALID_DOCUMENT,
            );
        }

        return $cuit;
    }

    // ==========================================
    // VALIDAR CONFIGURACIÓN
    // ==========================================

    private function validate(): void
    {
        if (trim($this->certificatePath) === '') {
            throw new ValidationException(
                'Debe indicar la ruta del certificado digital.',
                ValidationException::REQUIRED_FIELD,
            );
        }

        if (trim($this->privateKeyPath) === '') {
            throw new ValidationException(
                'Debe indicar la ruta de la clave privada.',
                ValidationException::REQUIRED_FIELD,
            );
        }

        if (
            $this->storagePath !== null
            && trim($this->storagePath) === ''
        ) {
            throw new ValidationException(
                'La ruta de almacenamiento no puede estar vacía.',
                ValidationException::INVALID_CONFIGURATION,
            );
        }
    }

    // ==========================================
    // ENTORNO
    // ==========================================

    public function environment(): string
    {
        return $this->production
            ? 'production'
            : 'homologation';
    }

    public function isProduction(): bool
    {
        return $this->production;
    }

    public function isHomologation(): bool
    {
        return !$this->production;
    }

    // ==========================================
    // CONTRASEÑA DE LA CLAVE PRIVADA
    // ==========================================

    public function privateKeyPassword(): ?string
    {
        return $this->privateKeyPassword;
    }

    // ==========================================
    // DIRECTORIO DE ALMACENAMIENTO
    // ==========================================

    public function storageDirectory(): string
    {
        if ($this->storagePath === null) {
            throw new ValidationException(
                'Debe configurar el directorio de almacenamiento.',
                ValidationException::INVALID_CONFIGURATION,
            );
        }

        return $this->storagePath;
    }

    // ==========================================
    // DIRECTORIO DE TICKETS
    // ==========================================

    public function ticketsDirectory(): string
    {
        return $this->joinPath(
            $this->storageDirectory(),
            'tickets',
            $this->environment(),
        );
    }

    // ==========================================
    // DIRECTORIO DE CERTIFICADOS
    // ==========================================

    public function certificatesDirectory(): string
    {
        return $this->joinPath(
            $this->storageDirectory(),
            'certificates',
            $this->environment(),
        );
    }

    // ==========================================
    // DIRECTORIO DE ARCHIVOS TEMPORALES
    // ==========================================

    public function temporaryDirectory(): string
    {
        return $this->joinPath(
            $this->storageDirectory(),
            'temp',
            $this->environment(),
        );
    }

    // ==========================================
    // CONSTRUIR RUTAS
    // ==========================================

    private function joinPath(
        string $base,
        string ...$segments
    ): string {

        return rtrim($base, '/\\')
            . DIRECTORY_SEPARATOR
            . implode(DIRECTORY_SEPARATOR, $segments);
    }

    // ==========================================
    // INFORMACIÓN DE DEPURACIÓN
    // ==========================================

    public function __debugInfo(): array
    {
        return [
            'cuit' => $this->cuit,

            'environment' => $this->environment(),

            'certificatePath' => $this->certificatePath,

            'privateKeyPath' => $this->privateKeyPath,

            'privateKeyPassword' => '[REDACTED]',

            'storagePath' => $this->storagePath,
        ];
    }
}
