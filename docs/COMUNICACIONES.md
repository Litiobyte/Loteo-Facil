# Comunicaciones y acceso por correo

Referencia funcional del módulo de comunicaciones (comunicados y cobranzas por
correo) y de los accesos con bienvenida y recuperación de contraseña.

## Uso administrativo

- **Administración → Comunicaciones:** crear un borrador de comunicado o cobranza,
  seleccionar propietarios (o todos), revisar la vista previa y confirmar.
  La publicación congela contenido y destinatarios; no se puede editar después.
- Se utiliza el correo del propietario y, solo si está vacío, el del usuario principal.
  Un correo inválido no activa el respaldo. Sin correo válido se conserva el comunicado
  en el portal, pero se omite el email. Los correos son individuales.
- Los recordatorios son manuales. El saldo pendiente y el vencido se recalculan
  al procesar cada envío; si ya no hay deuda, el correo se omite. No generan cobros.
- En el detalle administrativo se consultan los estados por destinatario y las
  aperturas detectadas. **Recuperar pendientes y fallidos** permite recuperar una
  interrupción de la cola sin reenviar destinatarios ya confirmados.
  Un resultado `uncertain` exige revisión con el proveedor antes de cualquier nuevo envío.
- **Portal → Mis comunicados:** acceso limitado al propietario principal o secundario
  asociado. La marca de lectura en el portal es independiente para cada usuario.

## Bienvenida y recuperación de contraseña

- Ambos accesos incluyen recuperación de contraseña. Las nuevas cuentas creadas desde
  Usuarios o la importación de propietarios reciben una bienvenida con enlace temporal
  para establecer contraseña, sin enviarla en texto plano. La acción de Usuarios permite
  reenviar invitaciones pendientes. Estos mensajes siempre usan el correo de la cuenta.
- La bienvenida permite establecer la contraseña durante 48 horas; la recuperación
  habitual conserva su vigencia de 60 minutos. Sus tokens son independientes y,
  tras un restablecimiento exitoso, se invalidan los enlaces de ambos tipos.
- Los correos de comunicaciones, bienvenida y recuperación usan los colores de
  Loteo Fácil, el nombre de la comunidad como remitente y su logo incrustado;
  si no hay un logo válido, se usa el de Loteo Fácil. La dirección del remitente
  sigue siendo `MAIL_FROM_ADDRESS`, autorizada por el proveedor.

## Seguimiento y privacidad

Cada email de comunicación incluye una imagen transparente con token aleatorio por
destinatario. Se registran primera/última apertura detectada y cantidad de solicitudes,
sin guardar IP ni agente del navegador en el módulo. El token identifica el envío,
no demuestra qué persona abrió un correo reenviado.

El bloqueo de imágenes puede ocultar aperturas reales; antivirus, cachés y precargas
pueden producir falsos positivos. **No es una constancia de lectura, entrega ni recepción
legal.** Informar del seguimiento en la política de privacidad de la instalación antes
de activarlo en producción. Los logs técnicos del servidor/proveedor tienen su propia
política de conservación.

## Preparación operativa

1. Aplicar las nuevas migraciones con `php artisan migrate` después de respaldar.
2. Configurar `APP_URL` público HTTPS, un remitente autorizado y los valores `MAIL_*`
   de un proveedor SMTP. Configurar SPF/DKIM/DMARC según ese proveedor.
   `MAIL_MAILER=log` es solo para desarrollo, no entrega correos reales.
3. Mantener una cola persistente (`QUEUE_CONNECTION=database`) y un worker activo:
   `php artisan queue:work --sleep=3 --timeout=60`.
   Reiniciar workers con `php artisan queue:restart` tras actualizar código/configuración.
4. Ajustar `COMMUNICATIONS_RATE_PER_MINUTE` al límite del proveedor (predeterminado: 30).
   `MAIL_TIMEOUT` predetermina 20 segundos y debe ser menor al timeout del worker;
   el `retry_after` de la conexión de cola debe superar el timeout del worker.
5. Ejecutar periódicamente `php artisan communications:prune-tracking` para eliminar
   los datos de apertura que superen `COMMUNICATIONS_RETENTION_DAYS` (365 por defecto).
   Tras interrupciones, `php artisan communications:recover-jobs` reencola pendientes
   y marca como inciertos los procesos de envío abandonados, sin reenviarlos.
6. Probar bienvenida, recuperación, comunicado y cobranza con cuentas controladas
   antes de un envío masivo. "Aceptado por proveedor" no confirma entrega al buzón.

No se incluyen WhatsApp, respuestas tipo chat, adjuntos, programación de campañas ni
recordatorios automáticos. La verificación automatizada usa transportes simulados:
no sustituye la prueba con el proveedor real ni la validación MySQL en ensayo.
