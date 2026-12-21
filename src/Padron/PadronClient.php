<?php

declare(strict_types=1);

namespace Webso\Arca\Padron;

use Webso\Arca\Auth\TicketManager;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Exceptions\ValidationException;
use Webso\Arca\Exceptions\WebServiceException;
use Webso\Arca\Contracts\SoapClientFactoryInterface;

final class PadronClient
{
    private const SERVICE = 'ws_sr_constancia_inscripcion';

    private const PERSON_METHOD = 'getPersona_v2';

    private readonly PadronConnection $connection;

    // ==========================================
    // CONSTRUCTOR
    // ==========================================

    public function __construct(
        ArcaConfig $config,
        TicketManager $ticketManager,
        ?SoapClientFactoryInterface $soapFactory = null,
    ) {
        $this->connection = new PadronConnection(
            config: $config,
            ticketManager: $ticketManager,
            soapFactory: $soapFactory,
        );
    }

    // ==========================================
    // ESTADO DE LOS SERVIDORES
    // ==========================================

    public function dummy(): array
    {
        $response = $this->connection->call('dummy');

        if (
            !isset($response->return)
            || !is_object($response->return)
        ) {
            throw new WebServiceException(
                message: 'El padrón no devolvió el estado de los servidores.',
                service: self::SERVICE,
                operation: 'dummy',
            );
        }

        $result = $response->return;

        $fields = [
            'appserver',
            'dbserver',
            'authserver',
        ];

        foreach ($fields as $field) {
            if (
                !isset($result->{$field})
                || !is_string($result->{$field})
                || trim($result->{$field}) === ''
            ) {
                throw new WebServiceException(
                    message: "Estado inválido del servidor {$field}.",
                    service: self::SERVICE,
                    operation: 'dummy',
                );
            }
        }

        return [
            'app_server' => $result->appserver,

            'db_server' => $result->dbserver,

            'auth_server' => $result->authserver,
        ];
    }

    // ==========================================
    // COMPROBAR DISPONIBILIDAD
    // ==========================================

    public function isAvailable(): bool
    {
        $status = $this->dummy();

        return $status['app_server'] === 'OK'
            && $status['db_server'] === 'OK'
            && $status['auth_server'] === 'OK';
    }

    // ==========================================
    // CONSULTAR CONTRIBUYENTE
    // ==========================================

    public function getPerson(string $cuit): array
    {
        $cuit = $this->normalizeCuit($cuit);

        $response = $this->connection->authenticatedCall(
            method: self::PERSON_METHOD,
            parameters: [
                'idPersona' => $cuit,
            ],
        );

        if (
            !isset($response->personaReturn)
            || !is_object($response->personaReturn)
        ) {
            throw new WebServiceException(
                message: 'ARCA no devolvió los datos del contribuyente.',
                service: self::SERVICE,
                operation: self::PERSON_METHOD,
            );
        }

        $person = $this->connection->toArray(
            $response->personaReturn,
        );

        $errors = $this->extractErrors($person);

        // ==========================================
        // ERRORES DE CONSTANCIA
        // ==========================================

        if (isset($person['errorConstancia'])) {
            throw new WebServiceException(
                message: 'ARCA no pudo obtener la constancia de inscripción.',
                service: self::SERVICE,
                operation: self::PERSON_METHOD,
                errors: $errors,
            );
        }

        // ==========================================
        // VALIDAR DATOS GENERALES
        // ==========================================

        if (
            !isset($person['datosGenerales'])
            || !is_array($person['datosGenerales'])
            || $person['datosGenerales'] === []
        ) {
            throw new WebServiceException(
                message: 'ARCA no devolvió los datos generales del contribuyente.',
                service: self::SERVICE,
                operation: self::PERSON_METHOD,
                errors: $errors,
            );
        }

        // ==========================================
        // VALIDAR IDENTIDAD
        // ==========================================

        $returnedCuit = $person['datosGenerales']['idPersona']
            ?? null;

        if (
            (!is_int($returnedCuit)
                && !is_string($returnedCuit))
            || (string) $returnedCuit !== $cuit
        ) {
            throw new WebServiceException(
                message: 'El CUIT devuelto por ARCA no coincide con el consultado.',
                service: self::SERVICE,
                operation: self::PERSON_METHOD,
                errors: $errors,
            );
        }

        return $person;
    }

    // ==========================================
    // OBTENER DATOS GENERALES
    // ==========================================

    public function getGeneralData(string $cuit): array
    {
        $person = $this->getPerson($cuit);

        return $person['datosGenerales'];
    }

    // ==========================================
    // OBTENER DOMICILIO FISCAL
    // ==========================================

    public function getFiscalAddress(string $cuit): ?array
    {
        $person = $this->getPerson($cuit);

        $address = $person['datosGenerales']['domicilioFiscal']
            ?? null;

        if ($address === null) {
            return null;
        }

        if (!is_array($address)) {
            throw new WebServiceException(
                message: 'ARCA devolvió un domicilio fiscal inválido.',
                service: self::SERVICE,
                operation: self::PERSON_METHOD,
            );
        }

        return $address;
    }

    // ==========================================
    // OBTENER NOMBRE O RAZÓN SOCIAL
    // ==========================================

    public function getName(string $cuit): ?string
    {
        $data = $this->getGeneralData($cuit);

        $businessName = $data['razonSocial'] ?? null;

        if (
            is_string($businessName)
            && trim($businessName) !== ''
        ) {
            return trim($businessName);
        }

        $lastName = $data['apellido'] ?? '';

        $firstName = $data['nombre'] ?? '';

        $name = trim(
            (is_string($lastName) ? $lastName : '')
                . ' '
                . (is_string($firstName) ? $firstName : '')
        );

        return $name !== '' ? $name : null;
    }

    // ==========================================
    // OBTENER ESTADO DEL CUIT
    // ==========================================

    public function getStatus(string $cuit): ?string
    {
        $data = $this->getGeneralData($cuit);

        $status = $data['estadoClave'] ?? null;

        return is_string($status)
            ? $status
            : null;
    }

    // ==========================================
    // COMPROBAR CUIT ACTIVO
    // ==========================================

    public function isActive(string $cuit): bool
    {
        return $this->getStatus($cuit) === 'ACTIVO';
    }

    // ==========================================
    // EXTRAER ERRORES DEL PADRÓN
    // ==========================================

    private function extractErrors(array $person): array
    {
        $errors = [];

        $sections = [
            'errorConstancia',
            'errorMonotributo',
            'errorRegimenGeneral',
        ];

        foreach ($sections as $section) {
            if (!isset($person[$section])) {
                continue;
            }

            $data = $person[$section];

            if (!is_array($data)) {
                $errors[] = [
                    'Code' => $section,
                    'Msg' => 'Formato de error inválido.',
                ];

                continue;
            }

            $messages = $data['error'] ?? [];

            if (is_string($messages)) {
                $messages = [$messages];
            }

            if (is_array($messages)) {
                foreach ($messages as $message) {
                    if (
                        is_string($message)
                        && trim($message) !== ''
                    ) {
                        $errors[] = [
                            'Code' => $section,
                            'Msg' => $message,
                        ];
                    }
                }
            }

            if (
                isset($data['mensaje'])
                && is_string($data['mensaje'])
                && trim($data['mensaje']) !== ''
            ) {
                $errors[] = [
                    'Code' => $section,
                    'Msg' => $data['mensaje'],
                ];
            }
        }

        return $errors;
    }

    // ==========================================
    // NORMALIZAR Y VALIDAR CUIT
    // ==========================================

    private function normalizeCuit(string $cuit): string
    {
        $cuit = str_replace(
            ['-', ' '],
            '',
            trim($cuit),
        );

        if (!preg_match('/\A[0-9]{11}\z/', $cuit)) {
            throw new ValidationException(
                'El CUIT debe contener 11 dígitos.',
                ValidationException::INVALID_DOCUMENT,
            );
        }

        $weights = [
            5,
            4,
            3,
            2,
            7,
            6,
            5,
            4,
            3,
            2,
        ];

        $sum = 0;

        foreach ($weights as $index => $weight) {
            $sum += (int) $cuit[$index] * $weight;
        }

        $checkDigit = (11 - ($sum % 11)) % 11;

        if ($checkDigit !== (int) $cuit[10]) {
            throw new ValidationException(
                'El dígito verificador del CUIT es inválido.',
                ValidationException::INVALID_DOCUMENT,
            );
        }

        return $cuit;
    }

    // ==========================================
    // INFORMACIÓN DE DEPURACIÓN
    // ==========================================

    public function __debugInfo(): array
    {
        return [
            'connection' => $this->connection->__debugInfo(),
        ];
    }
}
