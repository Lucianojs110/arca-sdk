# Webso ARCA SDK

SDK de código abierto para integrar aplicaciones PHP con los servicios web de ARCA (Agencia de Recaudación y Control Aduanero) de Argentina, anteriormente AFIP.

![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-green)
[![Tests](https://github.com/Lucianojs110/arca-sdk/actions/workflows/tests.yml/badge.svg)](https://github.com/Lucianojs110/arca-sdk/actions/workflows/tests.yml)
[![Packagist Version](https://img.shields.io/packagist/v/webso-online/arca-sdk)](https://packagist.org/packages/webso-online/arca-sdk)
[![Packagist Downloads](https://img.shields.io/packagist/dt/webso-online/arca-sdk)](https://packagist.org/packages/webso-online/arca-sdk)

Desarrollado y mantenido por **Webso**.

## Acerca del proyecto

Webso ARCA SDK tiene como objetivo simplificar la integración de aplicaciones y sistemas empresariales con los servicios fiscales de Argentina.

Una librería moderna, gratuita e independiente de frameworks, diseñada para desarrolladores, empresas de software, sistemas ERP, puntos de venta y plataformas de comercio electrónico.

## Características

- Código abierto bajo licencia MIT.
- Gratuito para uso personal y comercial.
- Sin suscripciones obligatorias.
- Sin intermediarios.
- Sin límites artificiales de comprobantes.
- Sin telemetría.
- Comunicación directa con ARCA.
- Compatible con PHP nativo y Laravel.
- Configuración para múltiples contribuyentes.
- Entornos de homologación y producción.
- Pruebas unitarias automatizadas.
- Documentación en español.

## Instalación

Mediante Composer:

```bash
composer require webso-online/arca-sdk
```

## Requisitos

- PHP 8.2 o superior.
- Composer 2.
- Extensión SOAP.
- Extensión OpenSSL.
- Extensión SimpleXML.
- Extensión DOM.
- Extensión LibXML.
- Certificado digital y clave privada para los servicios que requieran autenticación.

## Documentación

La documentación oficial del proyecto está disponible en:

**[https://webso.online/arca-sdk-docs/](https://webso.online/arca-sdk-docs/)**

Incluye:

- Instalación y configuración.
- Generación de certificados digitales.
- Autenticación WSAA.
- Facturación electrónica.
- Consulta de contribuyentes.
- Ejemplos de integración con PHP.
- Ejemplos de integración con Laravel.
- Manejo de errores.

## Compatibilidad

Webso ARCA SDK es una librería PHP independiente que puede integrarse con:

- PHP nativo.
- Laravel.
- Symfony.
- CodeIgniter.
- Slim Framework.
- Sistemas ERP y POS.
- Aplicaciones y servicios API.

No requiere instalar ningún framework.

## Entornos

| Entorno | Descripción |
|---------|-------------|
| Homologación | Desarrollo, integración y pruebas. |
| Producción | Operaciones fiscales reales. |

## Seguridad

Los certificados, claves privadas y tickets de acceso permanecen bajo el control de cada aplicación.

La librería no requiere enviar credenciales a servidores de Webso ni utilizar servicios intermediarios.

Nunca publiques certificados privados, claves, tokens o información fiscal confidencial en repositorios públicos.

## Desarrollo

Instalar las dependencias:

```bash
composer install
```

Validar la configuración:

```bash
composer validate --strict
```

Ejecutar las pruebas automatizadas:

```bash
composer test
```

El proyecto utiliza PHPUnit y GitHub Actions para ejecutar automáticamente las pruebas en las siguientes versiones de PHP:

- PHP 8.2.
- PHP 8.3.
- PHP 8.4.
- PHP 8.5.

Las pruebas unitarias no requieren certificados reales ni conexiones con los servicios de ARCA.

## Versionado

El proyecto utiliza versionado semántico (SemVer).

Las versiones anteriores a `1.0.0` pueden incorporar cambios incompatibles mientras se estabiliza la interfaz pública.

## Contribuciones

Las contribuciones de la comunidad son bienvenidas.

Podés colaborar reportando errores, proponiendo funcionalidades, mejorando la documentación o enviando pull requests.

## Soporte profesional

Webso ofrece servicios de:

- Integración de facturación electrónica.
- Desarrollo de sistemas ERP y POS.
- Desarrollo de software a medida.
- Integración de APIs.
- Automatización de procesos empresariales.
- Consultoría y soporte técnico.

La contratación de estos servicios es completamente opcional y no condiciona el acceso a la librería.

## Autor y contacto

Desarrollado y mantenido por **Luciano — Webso**.

- **Web:** [webso.online](https://webso.online)
- **Email:** [lucianojs110@gmail.com](mailto:lucianojs110@gmail.com)
- **GitHub:** [Lucianojs110](https://github.com/Lucianojs110)

## Licencia

Webso ARCA SDK se distribuye bajo la licencia MIT.

Consultá el archivo [LICENSE](LICENSE) para conocer los términos completos.

## Aviso legal

Webso ARCA SDK es un proyecto independiente, desarrollado a partir de las especificaciones técnicas oficiales de ARCA.

No es un producto oficial de ARCA ni cuenta necesariamente con su aprobación, certificación o respaldo institucional.

Cada usuario es responsable de verificar la correcta configuración de sus aplicaciones y el cumplimiento de las obligaciones fiscales correspondientes.

---

**Webso ARCA SDK**

Desarrollado en Argentina por [Webso](https://webso.online).