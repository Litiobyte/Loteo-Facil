# Enhanced Date Pickers — Progreso

> Fuente de verdad del avance del rediseño global de date pickers.
> Actualizar después de completar cada etapa. No marcar tareas sin verificar.

## 0. Contexto técnico verificado

- Laravel 13.45.0, Filament v5.12.3, Livewire v4.4.10, Tailwind v4, Alpine (bundled con Filament/Livewire).
- Sin librerías externas de datepicker (composer.json/package.json limpios).
- Paneles: `admin` (default) y `owner`; ambos inyectan `filament.branding.design-tokens` vía render hook `HEAD_END` y **no** usan tema Vite propio (CSS `fi-*` precompilado de Filament + tokens `--lf-*`).
- Design system: `docs/design-system.md` + tokens `--lf-*` (verde primario `#1e6432`, radios 6/10/14px, borde `#dce5df`).
- Locale: `es` (único), timezone `UTC`. `lang/es/validation.php` existe; no existe `lang/en`.
- Filament `DateTimePicker` no-nativo: estado interno `Y-m-d H:i:s` (DateTimeStateCast), Alpine `dateTimePickerFormComponent` con x-load, `wire:ignore`, `$wire.$entangle(...)`, `convert_date_format()` para pasar formato PHP → tokens day.js.

## 1. Auditoría inicial (completada)

### Inventario de implementaciones de selección de fecha

**A. Filament `DatePicker` (solo fecha; 0 usos de `DateTimePicker`/`TimePicker` en `app/`)**

| Archivo | Campo(s) | Config clave |
|---|---|---|
| Admin/ExpenseResource.php | expense_date (L154), due_date (L164), recurrence_end_date (L185), due_date común (L792), duplicar expense_date/due_date (L813/819), target_month (L1053, displayFormat m/Y) | native(false), d/m/Y, maxDate, live, afterOrEqual |
| Admin/CollectionResource.php | collection_date (L122) | native(false), d/m/Y, maxDate(now), required |
| Admin/ExpenseFundingPayments/ExpenseFundingPaymentResource.php | payment_date (L73, L225, L327) | native(false), d/m/Y, maxDate(now), required |
| Admin/Resources/ShareHoldingResource.php | reference_date (L201), acquired_at (L225) | maxDate(today), default today |
| Admin/Resources/Documents/DocumentResource.php | document_date (L79) | native(false) |
| Admin/Resources/AccountingPeriods/Schemas/AccountingPeriodForm.php | period_start/period_end (L90/94) | native(false), required, sincronizados por year/month |
| Admin/Pages/HistoricalReconciliation.php | payment_date (L136), cutoff_date (L172), effective_date (L180) | **native()**, rules `date_format:Y-m-d` |
| Owner/Collections/MyCollectionsResource.php | collection_date (L61), from/to filtro (L163/164) | native(false), d/m/Y |
| Owner/Cobros/MisCobrosResource.php | from/to filtro (L140/141) | native(false) |

Total: 49 ocurrencias en 9 archivos.

**B. Filtros de tabla Desde/Hasta (7, candidatos a range picker)**

expense_date_range (ExpenseResource L734), collection_date_range (CollectionResource L576), due_date_range (PartnerChargeResource L290), payment_date_range (ExpenseFundingPaymentResource L192), document_date (DocumentResource L114), due_date_range (MisCobrosResource L137, from/to), collection_date_range (MyCollectionsResource L160, from/to). Todos `whereBetween` sobre columnas date; keys `from`/`until` (admin) o `from`/`to` (owner).

Filtros rápidos tipo toggle (mes pasado, este mes, etc.) en CollectionResource L599, ExpenseResource L757, MisCobrosResource L148–155, MyCollectionsResource L171–179: **no son date pickers; se conservan** (son atajos con lógica propia).

**C. `<input type="date">` nativo en Blade/Livewire**

- `resources/views/filament/admin/widgets/expenses-overview.blade.php` L15/19: customFrom/customTo (wire:model.live).
- `resources/views/filament/owner/pages/estado-de-cuenta.blade.php` L41/42: desde/hasta (wire:model.live).

**D. Selectores de período (no reemplazar — no son date pickers de fecha real)**

- `financial-trend-chart.blade.php`: select `$period` (all/current/previous…).
- `expenses-overview.blade.php` L7: select `$period` (permite "custom" → muestra inputs de fecha, que sí se reemplazan).
- `ExpenseResource` L1053 `target_month`: DatePicker usado como selector Mes/Año (displayFormat `m/Y`); el servidor hace `startOfMonth()`. Se mantiene como EnhancedDatePicker con displayFormat `m/Y` (excepción documentada en §6).

**E. Otros**

- `app/Filament/Forms/FinancialReceipt.php`: sin DatePickers.
- `app/Livewire/DocumentManager.php` (+ vistas): sin selección de fecha.
- Tests: `tests/Feature/FilamentMonthlyClosingUiTest.php` usa `dateStartsWith()` (tolerante a `Y-m-d` y `Y-m-d H:i:s`).

## 2. Arquitectura propuesta

**Un solo motor de calendario (Alpine) + dos componentes Filament + helpers PHP:**

- `app/Filament/Components/EnhancedDatePicker.php` — extiende `Filament\Forms\Components\DatePicker`. Siempre no-nativo (override `isNative()`), estado interno **`Y-m-d`** (evita desplazamientos por timezone y respeta reglas `date_format:Y-m-d` existentes), `toEmbeddedHtml()` propio reutilizando clases `fi-*` + panel con atajos.
- `app/Filament/Components/EnhancedDateRangePicker.php` — extiende `Field`; estado `['from' => 'Y-m-d', 'to' => 'Y-m-d']`, dos meses lado a lado, hover preview, footer Reset/Cancelar/Aplicar con borrador.
- `app/Filament/Tables/Filters/DateRangeFilter.php` — envoltorio de `Filter` con el range picker; normaliza estado legacy `{from,until}`/`{from,to}` guardado en filtros persistidos.
- `app/Filament/Components/DateShortcuts.php` — resolución server-side de atajos/presets (testable): single (`today`, `yesterday`, `7_days_ago`, `start_of_month`, `end_of_month`, `end_of_previous_month`, `tomorrow`, `in_15_days`, `in_30_days`) y rangos (`today`, `yesterday`, `last_7_days`, `last_30_days`, `last_90_days`, `this_month`, `previous_month`, `this_quarter`, `previous_quarter`, `this_year`, `previous_year`, `last_12_months`, `last_24_months`, `custom`).
- `resources/views/filament/forms/components/lf-datepicker-assets.blade.php` — CSS (clases `lf-dp-*` con tokens `--lf-*`, dark mode) + JS (Alpine.data `lfDatePicker`) registrado vía render hook en ambos paneles. Un motor: modo `single` (commit inmediato) y modo `range` (borrador + Aplicar/Cancelar/Reset).
- `resources/views/components/lf-date-picker.blade.php` / `lf-date-range-picker.blade.php` — componentes Blade planos para vistas Livewire (`$wire.entangle(...).live`), reutilizan el mismo motor y CSS.
- Labels/messages traducibles en `lang/es/datepickers.php` (nada hardcodeado en el motor).

**Decisiones técnicas clave:**

1. Estado interno `Y-m-d` (override `getInternalFormat()`): satisface `date_format:Y-m-d` (HistoricalReconciliation), evita mutaciones por hora/zona y simplifica casts. Compatible con `dateStartsWith()` del test de cierres contables.
2. `native()` pasa a no-op (no quedará input nativo de fecha); los `->native()` existantes se conservan en las llamadas.
3. Min/max reutilizan `minDate()/maxDate()` de Filament (reglas de validación heredadas) + bloqueo en la grilla.
4. Filtros de rango: nuevo `DateRangeFilter` que mantiene el nombre del filtro y normaliza el estado legacy (`from`/`until` plano) para no romper filtros guardados.
5. Atajos resueltos server-side al render (deterministas y testeables); el JS solo aplica valores.
6. Sin dependencias nuevas; JS propio (~1 motor), sin x-load (script global vía render hook `HEAD_END` como ya hace `design-tokens`).
7. `target_month` (m/Y) se soporta con displayFormat `MM/YYYY` y parsing manual `M/YYYY` (día = 01); sin modo mes/año dedicado. Excepción documentada.
8. Widget `expenses-overview` y página `estado-de-cuenta`: se reemplazan los inputs nativos por el Blade range component con dos entangles live (misma semántica wire:model.live).
9. Selectores de período tipo select (`$period`) no son reemplazados: no representan un rango de fechas seleccionable directamente (documentado).

## 3. Etapas

- [x] 1. Auditoría de implementaciones existentes
- [x] 2. Arquitectura compartida y API de configuración
- [x] 3. Funcionalidad compartida de calendario (motor Alpine + DateShortcuts)
- [x] 4. `EnhancedDatePicker`
- [x] 5. `EnhancedDateRangePicker` (+ `DateRangeFilter`)
- [x] 6. Localización y comportamiento responsive
- [x] 7. Reemplazo global de componentes e implementaciones inline
- [x] 8. Eliminación de código obsoleto
- [x] 9. Pruebas automatizadas y visuales
- [x] 10. Auditoría global final

## 4. Checklist de reemplazo

Verificado arriba (todos los ítems completos).

- [x] ExpenseResource (6 campos + filtro)
- [x] CollectionResource (1 + filtro)
- [x] ExpenseFundingPaymentResource (3 + filtro)
- [x] ShareHoldingResource (2)
- [x] DocumentResource (1 + filtro)
- [x] AccountingPeriodForm (2)
- [x] HistoricalReconciliation (3, nativos)
- [x] PartnerChargeResource (filtro)
- [x] MyCollectionsResource (1 + filtro)
- [x] MisCobrosResource (filtro)
- [x] FundingCollectionsRelationManager (2)
- [x] expenses-overview widget (2 inputs nativos)
- [x] estado-de-cuenta (2 inputs nativos)

## 5. Checklist de pruebas

- [x] Unit: DateShortcuts (today/yesterday/meses/trimestres/años/límites, año bisiesto) — `tests/Feature/EnhancedDatePickersTest.php`
- [x] Unit: EnhancedDatePicker round-trip de estado (`Y-m-d` sin hora), min/max vía Validator, maxDate en CreateExpense
- [x] Unit: EnhancedDateRangePicker (from<=to, min/max, valores malformados) vía Validator
- [x] Unit: DateRangeFilter (query whereDate inclusiva, estado legacy `from`/`until` con hora) — `ExpensesListOverviewTest`
- [x] Feature: formularios (fill/dehydrate) y filtros de tabla con los nuevos componentes
- [x] Suite completa existente: 1273/1278 (+3 skipped); únicos fallos preexistentes del WIP del usuario (RecurringExpenseService)
- [x] Visual con navegador (Chrome, http://127.0.0.1:8000): single picker en Crear Gasto (atajos Hoy/Ayer/Inicio del mes, Monday-first `lun..dom`, español vía Intl, hoy destacado, selección `10/12/2026`, cierre automático, botón Limpiar); range picker en filtros de Gastos (2 calendarios dic+ene side-by-side, presets Este mes/Trimestre/Año server-side, borrador con inicio/fin/días intermedios destacados, inputs manuales, footer Limpiar/Cancelar/Aplicar, Apply muestra `10/12/2026 — 20/12/2026` y cierra); dark mode (fondo #111827, texto claro, borde sutil); entangle apuntando a `tableDeferredFilters.*` (filtros diferidos de Filament)

## 6. Excepciones documentadas

1. **Selectores de período tipo `select`** (`$period` en CollectionsTrendChartWidget y ExpensesOverviewWidget; filtros rápidos tipo toggle en tablas): no son date pickers, no se reemplazan.
2. **`target_month` (m/Y)**: sigue siendo un DatePicker de fecha completa con display `MM/YYYY`; el servidor normaliza a `startOfMonth()`. No se creó un componente MonthPicker separado para un único caso de uso.
3. **Displays de fecha de solo lectura** (badges, columnas de texto, timestamps): no son selectores; no se tocan.
4. **Filtros rápidos tipo toggle** en recursos (mes pasado/este mes/...): se mantienen junto al nuevo range filter; complementan, no duplican.

## 7. Problemas pendientes

- **Preexistente (no relacionado con este módulo):** 2 tests fallan por el WIP del usuario en `app/Domain/Expenses/Services/RecurringExpenseService.php` (`test_recurring_form_creates_series_and_future_actions_delegate`, `test_admin_can_reuse_supplier_on_expense_and_recurring_series`). Verificado aislando con `git stash`: sin el WIP pasan; con los componentes nuevos presentes y sin el WIP también pasan.

## 8. Notas de implementación

- **Estado interno `Y-m-d`** (override `getInternalFormat()`): sin componente de hora ni zona horaria; satisface las reglas `date_format:Y-m-d` de HistoricalReconciliation y evita desplazamientos de día. Compatible con el test de cierres (`dateStartsWith`).
- **Min/max planos**: `getMinDate()/getMaxDate()` sobrescritos a fecha pura; las reglas heredadas `after_or_equal/before_or_equal` comparan correctamente.
- **`whereDate` en DateRangeFilter**: en SQLite una columna datetime comparada como texto con límites `Y-m-d` excluiría el día límite (`whereBetween`); `whereDate` conserva el comportamiento inclusivo de la implementación anterior en cualquier motor.
- **Normalización legacy del filtro**: `normalizeDate()` con `Carbon::parse` (replica el helper `FilterDate` eliminado); acepta `Y-m-d` y `Y-m-d H:i:s` de los filtros persistidos por los usuarios.
- **Atajos/presets server-side** (`DateShortcuts`): deterministas y testeables; el motor JS solo aplica valores y respeta días deshabilitados (guard en `applyShortcut`). Presets de meses completos: `last_12/24_months` = 12/24 meses calendario terminando en el mes actual; `last_7/30/90_days` = ventanas inclusivas de N días.
- **Motor Alpine único** (`lfDatePicker`): single commit inmediato; range con borrador + Aplicar/Cancelar/Reset (`autoApply()` opcional). Aritmética UTC pura. Registrado vía render hook `HEAD_END` en ambos paneles (sin x-load ni dependencias nuevas); JS verificado con `node --check`.
- **Filtros diferidos**: el range field entangla `tableDeferredFilters.<filtro>.range.{from,to}`; el borrador se aplica al pulsar Aplicar del panel y Filament sincroniza con la siguiente request (comportamiento estándar).
- **Pitfalls corregidos durante el desarrollo**: imports duplicados por script bulk (dedupe final), `presets` del filtro evaluado lazy (closure), `:presets="$rangePresets"` en Blade, `previous_quarter` con mutación de Carbon, validación get/set de Alpine en object literal.
- **Anclaje del panel (fix de posicionamiento)**: `.lf-dp { position: relative; }` — ni `fi-input-wrp` ni ancestros intermedios de Filament tienen `position` (el panel nativo de Filament es `absolute` anclado al documento si no hay ancestro posicionado). Con el wrapper como ancla, el panel queda a 6px bajo el input y alineado a la izquierda (`gapPx: 6`, `leftDeltaPx: 0` medido en navegador). `z-index: 70` sobre los máximos page-level del tema (50/40); los overlays de modal (100+) son ancestros y no compiten. Verificado flip-up cuando el campo queda bajo el pliegue (`spaceBelow < alto del panel` → panel 6px sobre el input).
- `pint --dirty` aplicado; suite verde salvo fallos preexistentes del WIP del usuario (§7).
