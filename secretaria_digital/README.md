# Liber | Secretaría Digital 24/7 — v1.0
Paquete de referencia portable (Python 3.12, SQLite para pruebas, HTML). No se dispone del repositorio ni esquema real de Liber; no ejecutar migraciones directamente en producción. El desarrollador debe adaptar autenticación, entidades, almacenamiento y firma institucional. No contiene datos reales.

## Inicio
Desde esta carpeta: `python -m unittest -v`. Abrir frontend/index.html para visualizar catálogo y solicitud en modo demostración. La interfaz no está conectada al servidor real. El módulo backend es un servicio de dominio, no un servidor HTTP.
## Integración
1. Mapear identificadores del establecimiento, usuario, estudiante/funcionario y periodos.
2. Implementar adaptador de identidad y relación vigente; nunca aceptar rol o establecimiento desde el navegador.
3. Implementar adaptador de fuentes, devolviendo filas de texto verificadas y evidencia/versiones; validar periodos, registros cerrados y datos completos. RFID bruto no equivale a asistencia oficial.
4. Adaptar schema.sql a motor de producción con claves foráneas al núcleo; migración en staging, respaldo y rollback.
5. Conectar rutas API.md y frontend al portal autenticado. Revisar permisos sensibles por unidad y titular.
6. Implementar render PDF/QR real y firma autorizada; registrar hash, versión de plantilla y snapshot inmutable en almacenamiento privado. No usar firma simulada como oficial.
7. Validar formatos con UTP, dirección y sostenedor; documentos institucionales no sustituyen certificados oficiales ministeriales.
8. Conectar cola de notificaciones sin datos sensibles y confirmar recepción física. Habilitar emisión automática solo por establecimiento y documento con autorización explícita.
9. Ejecutar pruebas y checklist antes de puesta en marcha.

