# Contrato de integración REST (propuesto)
Prefijo /api/v1/certificates. Identidad y establecimiento obtenidos de sesión validada, no del cuerpo. Respuestas JSON excepto PDF. 403 sin permiso, 404 fuera del ámbito, 409 estado incompatible, 422 datos incompletos.
- GET /types: catálogo habilitado y autorizado.
- POST /requests: {type,subject_id,period,delivery}; devuelve id y status; clave de idempotencia.
- GET /requests y /requests/{id}: paginación y filtros autorizados.
- POST /requests/{id}/review, /approve, /reject: revisión, aprobación, rechazo (motivo).
- POST /requests/{id}/issue: cargar fuente validada y snapshot, renderizar plantilla aprobada, firmar, generar QR, guardar PDF privado y hash SHA-256; registrar folio único y token aleatorio (guardar hash); publicar estado disponible digital, o mantener aprobada hasta impresión confirmada. Transacción y outbox; idempotencia.
- POST /requests/{id}/print-ready: confirmar impresión y estado lista_retiro.
- POST /requests/{id}/pickup: confirmar identidad del receptor, fecha, funcionario y entrega.
- GET /documents/{id}/download: autorización actual, PDF privado, auditoría.
- POST /documents/{id}/revoke: motivo, anular y conservar historial.
- GET /verify/{token}: estado válido/anulado/no encontrado, sin identidad del titular; limitar frecuencia; nunca exponer contenido.
## Contrato del adaptador de datos
fetch(school,subject,type,period) -> {verified,complete,source_version,rows:[{label,value}],as_of}. Usar fuente de catalogo.json, validar pertenencia, periodo, integridad, y no emitir con datos ausentes. No permitir campos libres del solicitante en el certificado.
## Criterios de aceptación
Probar acceso entre establecimientos, titular no relacionado, rol revocado, informes sensibles, asistencia corregida, duplicación concurrente, fallos PDF/firma/notificación, anulación, verificación pública sin datos personales, descarga y retiro. Probar cada plantilla con casos reales anonimizados; confirmar reglas de promoción y formato con UTP. No activar emisión automática hasta aprobar reglas por tipo.

