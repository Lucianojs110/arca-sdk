# Webso ARCA SDK

SDK de código abierto para integrar aplicaciones PHP con los servicios
web de ARCA (Agencia de Recaudación y Control Aduanero) de Argentina,
anteriormente AFIP.

![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-green)
![Status](https://img.shields.io/badge/status-in_development-orange)
![Open Source](https://img.shields.io/badge/open-source-blue)

Desarrollado y mantenido por **Webso**.

## Acerca del proyecto

Webso ARCA SDK nace con el objetivo de simplificar la integración
de aplicaciones y sistemas empresariales con los servicios fiscales
de Argentina.

Buscamos ofrecer una librería moderna, gratuita, segura y fácil de
utilizar, evitando que cada desarrollador deba implementar desde cero
la autenticación, la comunicación SOAP, el manejo de certificados
digitales y la autorización de comprobantes electrónicos.

El proyecto está orientado a desarrolladores independientes,
empresas de software, sistemas ERP, puntos de venta, plataformas
de comercio electrónico y aplicaciones empresariales.

## Estado del proyecto

Actualmente, Webso ARCA SDK se encuentra en desarrollo activo.

La arquitectura y las interfaces públicas pueden sufrir cambios
hasta la publicación de la primera versión estable.

No se recomienda utilizar las versiones de desarrollo en entornos
productivos sin realizar previamente las pruebas correspondientes.

## Principios del proyecto

- Código abierto.
- Gratuito para uso personal y comercial.
- Sin suscripciones obligatorias.
- Sin intermediarios obligatorios.
- Sin límites artificiales de comprobantes.
- Sin telemetría ni seguimiento de usuarios.
- Comunicación directa con los servicios de ARCA.
- Independiente de frameworks.
- Compatible con PHP moderno.
- Documentación en español.
- Seguridad y privacidad desde el diseño.

## Funcionalidades previstas

### Autenticación — WSAA

- [ ] Autenticación mediante certificados digitales.
- [ ] Generación y firma de solicitudes de acceso.
- [ ] Obtención de tokens y firmas.
- [ ] Reutilización de tickets de acceso.
- [ ] Control automático de vencimientos.
- [ ] Administración de múltiples CUIT.
- [ ] Soporte para homologación y producción.

### Facturación electrónica — WSFEv1

- [ ] Emisión de facturas electrónicas.
- [ ] Emisión de notas de crédito.
- [ ] Emisión de notas de débito.
- [ ] Autorización de comprobantes mediante CAE.
- [ ] Consulta del último comprobante autorizado.
- [ ] Consulta de comprobantes emitidos.
- [ ] Consulta de puntos de venta.
- [ ] Asociación de comprobantes.
- [ ] Manejo de impuestos y tributos.
- [ ] Comprobantes en moneda nacional y extranjera.
- [ ] Consulta de cotizaciones.
- [ ] Consulta de parámetros fiscales.
- [ ] Recuperación de autorizaciones ante errores de comunicación.

### Padrón de contribuyentes

- [ ] Consulta de contribuyentes por CUIT.
- [ ] Consulta de información fiscal.
- [ ] Consulta de constancias de inscripción.
- [ ] Consulta de domicilios fiscales.
- [ ] Consulta de actividades económicas.
- [ ] Consulta de impuestos y condiciones tributarias.

### Herramientas adicionales

- [ ] Generación de datos para códigos QR fiscales.
- [ ] Validación de CUIT.
- [ ] Verificación del vencimiento de certificados.
- [ ] Diagnóstico de disponibilidad de servicios.
- [ ] Manejo estructurado de errores.
- [ ] Configuración multiempresa.
- [ ] Almacenamiento configurable de tickets de acceso.
- [ ] Pruebas automatizadas.

La disponibilidad de determinadas operaciones dependerá de los
servicios y permisos habilitados por ARCA para cada contribuyente.

## Requisitos

- PHP 8.2 o superior.
- Composer 2.
- Certificado digital y clave privada para los servicios utilizados.
- Acceso a Internet para la comunicación con ARCA.

### Extensiones de PHP

| Extensión | Finalidad |
|-----------|-----------|
| SOAP | Comunicación con los servicios web. |
| OpenSSL | Firma digital y manejo de certificados. |
| SimpleXML | Procesamiento de respuestas XML. |
| DOM | Construcción y manipulación de documentos XML. |
| LibXML | Procesamiento de documentos XML. |

## Instalación

Una vez publicado el paquete en Packagist, la instalación será
mediante Composer:

```bash
composer require webso/arca-sdk
```

Este comando estará disponible cuando se publique oficialmente
el paquete.

## Instalación para desarrollo

Desde el directorio del repositorio:

```bash
composer install
```

Verificar la configuración de Composer:

```bash
composer validate --strict
```

Regenerar el autoload:

```bash
composer dump-autoload
```

## Compatibilidad

Webso ARCA SDK se desarrolla como una librería PHP independiente.

Podrá integrarse en aplicaciones desarrolladas con:

- PHP nativo.
- Laravel.
- Symfony.
- CodeIgniter.
- Slim Framework.
- Sistemas ERP.
- Sistemas POS.
- Plataformas de comercio electrónico.
- Aplicaciones y servicios API.

No será necesario instalar un framework para utilizar la librería.

## Entornos

La librería contemplará dos entornos de trabajo:

| Entorno | Descripción |
|---------|-------------|
| Homologación | Desarrollo, integración y pruebas. |
| Producción | Operaciones fiscales reales. |

Ambos entornos deberán mantener configuraciones, certificados
y sesiones de autenticación independientes.

## Arquitectura

El proyecto utilizará una arquitectura modular que permita incorporar
nuevos servicios de ARCA sin modificar las integraciones existentes.

La estructura prevista es:

```text
arca-sdk/
├── src/
│   ├── Auth/
│   ├── Configuration/
│   ├── Contracts/
│   ├── Exceptions/
│   ├── Services/
│   ├── Support/
│   └── Arca.php
├── resources/
│   └── wsdl/
├── examples/
├── tests/
├── .gitignore
├── composer.json
├── LICENSE
└── README.md
```

### Namespace

El namespace principal de la librería será:

```php
Webso\Arca
```

El proyecto utilizará el estándar de autoload PSR-4.

## Seguridad

La seguridad de los datos fiscales y las credenciales es una
prioridad del proyecto.

La librería se diseñará considerando los siguientes criterios:

- Los certificados y las claves privadas permanecerán bajo el
  control de cada aplicación.
- Las credenciales no deberán almacenarse en el código fuente.
- Los tokens y las firmas no deberán exponerse en registros
  de diagnóstico.
- Las conexiones deberán utilizar HTTPS y verificar los
  certificados del servidor.
- Los tickets de acceso estarán separados por contribuyente,
  servicio y entorno.
- Las credenciales no serán enviadas a servidores de Webso.
- No se incorporarán mecanismos de telemetría.
- Las operaciones de autorización deberán contemplar la
  recuperación ante errores y respuestas inciertas.

Nunca publiques certificados privados, claves, tokens ni
información fiscal confidencial en GitHub o en los reportes
de errores.

## Pruebas automatizadas

El proyecto utilizará PHPUnit para las pruebas de desarrollo.

Una vez incorporados los tests, podrán ejecutarse mediante:

```bash
composer test
```

Se priorizarán las pruebas relacionadas con:

- Autenticación.
- Configuración.
- Manejo de certificados.
- Procesamiento de respuestas.
- Validaciones.
- Vencimiento de tokens.
- Manejo de excepciones.
- Recuperación de comprobantes.
- Comunicación con los servicios web.

Las pruebas automatizadas no deberán emitir comprobantes
en producción.

## Documentación

La documentación del proyecto estará disponible en español.

Se incorporarán progresivamente:

- Guías de instalación.
- Configuración inicial.
- Generación de certificados.
- Ejemplos de autenticación.
- Emisión de comprobantes.
- Consultas de contribuyentes.
- Integración con Laravel.
- Integración con sistemas ERP y POS.
- Resolución de errores frecuentes.
- Tutoriales y contenido audiovisual.

## Roadmap

### Etapa 1 — Núcleo de la librería

- [x] Creación del proyecto.
- [x] Configuración de Composer.
- [x] Configuración del namespace.
- [x] Definición de requisitos.
- [ ] Sistema de configuración.
- [ ] Manejo de excepciones.
- [ ] Cliente SOAP.
- [ ] Gestión de certificados.
- [ ] Autenticación WSAA.
- [ ] Administración de tickets de acceso.

### Etapa 2 — Facturación electrónica

- [ ] Implementación de WSFEv1.
- [ ] Autorización de comprobantes.
- [ ] Consulta de comprobantes.
- [ ] Notas de crédito y débito.
- [ ] Recuperación ante fallos de comunicación.
- [ ] Consulta de parámetros fiscales.

### Etapa 3 — Servicios complementarios

- [ ] Padrón de contribuyentes.
- [ ] Constancias de inscripción.
- [ ] Herramientas fiscales.
- [ ] Diagnóstico de servicios.
- [ ] Integración multiempresa.

### Etapa 4 — Publicación

- [ ] Pruebas en homologación.
- [ ] Integración con SimpleERP.
- [ ] Documentación técnica.
- [ ] Ejemplos de implementación.
- [ ] Publicación en GitHub.
- [ ] Publicación en Packagist.
- [ ] Primera versión estable.

## Versionado

El proyecto utilizará versionado semántico (SemVer).

```text
MAJOR.MINOR.PATCH
```

- MAJOR: cambios incompatibles con versiones anteriores.
- MINOR: nuevas funcionalidades compatibles.
- PATCH: correcciones de errores y mejoras menores.

Las versiones anteriores a `1.0.0` podrán incluir cambios
incompatibles mientras se estabiliza la interfaz pública.

## Contribuciones

Las contribuciones de la comunidad serán bienvenidas.

Podés colaborar mediante:

- Reporte de errores.
- Propuestas de funcionalidades.
- Mejoras de documentación.
- Ejemplos de integración.
- Correcciones de código.
- Pruebas automatizadas.

Las contribuciones deberán respetar las prácticas de seguridad
del proyecto y no incluir credenciales ni información fiscal real.

## Soporte profesional

Webso ARCA SDK es un proyecto gratuito y de código abierto.

Para empresas y desarrolladores que necesiten asistencia
profesional, Webso ofrece servicios de:

- Integración de facturación electrónica.
- Consultoría tecnológica.
- Desarrollo de sistemas ERP y POS.
- Desarrollo de software a medida.
- Integración de APIs.
- Automatización de procesos empresariales.
- Integración con plataformas de comercio electrónico.
- Mantenimiento y modernización de aplicaciones.
- Soporte técnico especializado.

La contratación de estos servicios es completamente opcional
y no condiciona el acceso a las funcionalidades de la librería.

## Desarrollo independiente

Webso ARCA SDK es una implementación independiente de los
servicios web de ARCA, desarrollada por Webso a partir de
las especificaciones técnicas oficiales.

El proyecto utiliza una arquitectura propia, orientada a
la simplicidad, la seguridad, la extensibilidad y la
compatibilidad con PHP moderno.

## Autor y contacto

Desarrollado y mantenido por **Luciano — Webso**.

- **Email:** [lucianojs110@gmail.com](mailto:lucianojs110@gmail.com)
- **Teléfono:** 345441604
- **GitHub:** [Lucianojs110](https://github.com/Lucianojs110)

Para consultas técnicas, integraciones comerciales,
soporte y propuestas de colaboración, no dudes en contactarme.

## Licencia

Webso ARCA SDK se distribuye bajo la licencia MIT.

Consultá el archivo [LICENSE](LICENSE) para conocer los términos
completos de la licencia.

## Aviso legal

Webso ARCA SDK es un proyecto independiente.

No es un producto oficial de ARCA ni cuenta necesariamente
con su aprobación, certificación o respaldo institucional.

Cada usuario es responsable de verificar la correcta configuración
de sus aplicaciones y el cumplimiento de las obligaciones fiscales
que correspondan.

## Acerca de Webso

Webso desarrolla soluciones tecnológicas orientadas a la gestión
empresarial, la integración de sistemas y la automatización
de procesos.

Creemos que compartir conocimiento y desarrollar herramientas
de código abierto contribuye al crecimiento de la comunidad
tecnológica.

---




**Webso ARCA SDK**

Desarrollado en Argentina por Webso.