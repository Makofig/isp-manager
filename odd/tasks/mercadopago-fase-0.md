# Mercado Pago — Fase 0: fundación de datos

**Objetivo:** corregir los 6 defectos que hoy afectan la cobranza en producción y preparar el modelo para la integración con Mercado Pago.
**Rama:** `main` (commits por unidad de trabajo)
**Runner de tests:** `php artisan test` (PHPUnit 11, SQLite en memoria)

## Specs

- **S1** — La zona horaria de la aplicación es `America/Argentina/Buenos_Aires` y se configura por `APP_TIMEZONE`.
- **S2** — Cada pago tiene `fecha_vencimiento` (date) calculada al generarse la cuota, con día configurable (`PAYMENT_DUE_DAY`, por defecto 10) y ajuste al último día del mes.
- **S3** — No pueden existir dos pagos para el mismo cliente y la misma cuota; la base lo impide con un índice único `(id_cliente, id_cuota)`.
- **S4** — Re-ejecutar la generación de cuotas no duplica pagos.
- **S5** — Se elimina la columna `pagos.num_cuotas` (guardaba el mes actual, no el número de cuota).
- **S6** — Cada pago tiene `estado_cobro` con los valores `pendiente`, `en_proceso`, `pagado`, `rechazado`, `reembolsado`, `vencido`, y `canal_cobro` con `presencial` o `mercadopago`.
- **S7** — Cada pago tiene identidad externa e idempotencia: `token` público único, `mp_preference_id`, `mp_payment_id`, y las tablas `pagos_intentos` y `webhook_eventos`.
- **S8** — El job de generación se despacha después del commit de la transacción, nunca dentro.
- **S9** — El cliente se crea y actualiza con `email` obligatorio y válido; hoy el formulario lo pide y el controller lo descarta.
- **S10** — Cada plan guarda `costo_mp`: el precio con recargo de Mercado Pago calculado como `costo / (1 - (fee% * (1 + IVA%)))`, con IVA 21% y fee configurable.
- **S11** — Un comando marca como `vencido` todo pago impago con `fecha_vencimiento` anterior a hoy.
- **S12** — Los recordatorios de mora usan `fecha_vencimiento`, no `created_at`.

## Tasks

| ID | Specs | Estado | Commit |
|----|-------|--------|--------|
| T1 | S1, S10 | Hecho (`.env.example` pendiente por el usuario: sin permiso de escritura) | `a1b5ee1` |
| T2 | S10 | Hecho | `a1b5ee1` / `a8f52dd` / `ec423bc` |
| T3 | S2, S5, S6, S7 | Hecho | `a8f52dd` |
| T4 | S2 | Hecho | `a1b5ee1` |
| T5 | S3, S4, S8, S10 | Hecho | `ec423bc` |
| T6 | S11, S12 | Hecho | `ec423bc` |
| T7 | S9 | Hecho | `2734cb9` |
| T8 | S10 | Hecho | `2734cb9` |
| T9 | — | Hecho (pint, phpstan, tests en verde) | `2734cb9` |

## Log

**L1 (2026-11-14):** el usuario pidió arreglar los 6 defectos detectados en `docs/MERCADOPAGO_AUTOMATION.md` y agregar el cálculo del recargo con IVA 21% al generar los planes.

**L2 (2026-11-14):** Fase 0 completada y verificada en local.`php artisan test` -> exit 0 (2 passed, 15 deprecated por el warning PDO::MYSQL_ATTR_SSL_CA de PHP 8.5; en CI es PHP 8.3 y corren como passed). `vendor/bin/pint --test` -> exit 0 (116 files). `vendor/bin/phpstan analyse` -> exit 0 (baseline regenerado: 26 -> 16 entradas). Commits: a1b5ee1, a8f52dd, ec423bc, 2734cb9. Pendiente fuera del repo: agregar las variables de entorno a .env.example (protegido por permisos).
