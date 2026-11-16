# Mercado Pago — Fase 3: Autoservicio y recurrencia

**Objetivo:** que el cliente reciba recordatorios automáticos, vea sus pagos, active débito automático y el sistema suspenda clientes morosos sin intervención manual. Un panel de conciliación para el admin cierra el circuito.
**Rama:** `feat/mercadopago-fase-3`
**Runner de tests:** `php artisan test` (PHPUnit 11, SQLite en memoria)

## Specs

- **S1** — Recordatorios por email al cliente: en el día de vencimiento (0), +3 días y +7 días. Comando `payments:send-reminders` programado diario a las 09:00. Notification `PaymentReminder` (channels: mail, database). Mailable `PaymentReminderMail`. No duplicar: tabla `payment_recordatorios` guarda `(id_pago, reminder_type)` unique. Un pago ya pagado (`estado=1`) no recibe recordatorio.
- **S2** — Página "mis pagos" por cliente: token a nivel cliente (campo `mp_client_token` en `cliente`) para ver todos los pagos del cliente. Route pública `/cliente/{client_token}` → lista de pagos con estado, monto, link de pago individual. Controller `PublicClientPaymentsController`.
- **S3** — Preapproval (débito automático) opt-in: método `createPreapproval` en `MercadoPagoGateway` + implementación en `HttpMercadoPagoGateway`. Comando `mp:preapproval {--client-id}` para registrar un cliente en débito automático. El sistema solo crea la preapproval cuando el cliente ya tiene al menos un pago aprobado previo. Guardar `mp_preapproval_id` en `cliente`.
- **S4** — Suspensión automática configurable: comando `clients:auto-suspend` que revisa clientes con pagos vencidos > N días y activa `is_banned = 1` en `cliente`. Configurable en `config/payments.php` con `auto_suspend_days` (default 30) y `auto_suspend_enabled` (default false). Cuando se suspende, envía `ClientSuspended` notification. La reactivación (`clients:auto-reactivate`) verifica que el pago pendiente esté cubierto.
- **S5** — Panel de conciliación en admin: Livewire `ReconciliationPanel` que muestra pagos `en_proceso` y `rechazado` de los últimos 30 días, con acciones: reintentar sync individual, ver detalles del intento en `pagos_intentos`. Route `/admin/reconciliation`.
- **S6** — Tests: recordatorios duplicados, suspensión automática, preapproval creation, panel carga sin error, token cliente válido/inválido. `BasicFlowTest` sigue verde.

## Tasks

| ID | Specs | Estado | Commit |
|----|-------|--------|--------|
| T1 | S1 | ✅ completed | 0765633 |
| T2 | S2 | ✅ completed | 0765633 |
| T3 | S3 | ✅ completed | 961e473 |
| T4 | S4 | ✅ completed | 961e473 |
| T5 | S5 | ✅ completed | bdb9395 |
| T6 | S6 | ✅ completed | a0fe053 |

## Log

**L1 (2026-11-15):** usuario pidió continuar con Fase 3 (recordatorios, autoservicio, preapproval, suspensión automática, conciliación).

**L2 (2026-11-15):** Fase 3 implementada en 3 workers paralelos (T1+T2, T3+T4, T5). Bugs encontrados y corregidos:
- `PaymentRecordatorio` modelo: faltaba `$timestamps = false` — la migración no tiene `created_at`/`updated_at`, el `create()` intentaba insertar esas columnas y fallaba silenciosamente.
- `Client` modelo: faltaba cast booleano para `is_banned` — PHPUnit `assertTrue`/`assertFalse` recibía enteros (0/1) en vez de booleanos estrictos.
- Tests: 55 tests pasan (44 previos + 11 nuevos de Fase 3), pint y phpstan limpios.
