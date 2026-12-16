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
- [ ] 3. Funcionalidad compartida de calendario (motor Alpine + DateShortcuts)
- [ ] 4. `EnhancedDatePicker`
- [ ] 5. `EnhancedDateRangePicker` (+ `DateRangeFilter`)
- [ ] 6. Localización y comportamiento responsive
- [ ] 7. Reemplazo global de componentes e implementaciones inline
- [ ] 8. Eliminación de código obsoleto
- [ ] 9. Pruebas automatizadas y visuales
- [ ] 10. Auditoría global final

## 4. Checklist de reemplazo

- [ ] ExpenseResource (6 campos + filtro)
- [ ] CollectionResource (1 + filtro)
- [ ] ExpenseFundingPaymentResource (3 + filtro)
- [ ] ShareHoldingResource (2)
- [ ] DocumentResource (1 + filtro)
- [ ] AccountingPeriodForm (2)
- [ ] HistoricalReconciliation (3, nativos)
- [ ] PartnerChargeResource (filtro)
- [ ] MyCollectionsResource (1 + filtro)
- [ ] MisCobrosResource (filtro)
- [ ] FundingCollectionsRelationManager (2)
- [ ] expenses-overview widget (2 inputs nativos)
- [ ] estado-de-cuenta (2 inputs nativos)

## 5. Checklist de pruebas

- [ ] Unit: DateShortcuts (today/yesterday/meses/trimestres/años/límites, año bisiesto)
- [ ] Unit: EnhancedDatePicker round-trip de estado (`Y-m-d`), min/max, disabledDates, nullable/required
- [ ] Unit: EnhancedDateRangePicker (from<=to, reset/clear, apply/cancel server-side, min/max)
- [ ] Unit: DateRangeFilter (query whereBetween, estado legacy from/until)
- [ ] Feature: formularios (fill/dehydrate) y filtros de tabla con los nuevos componentes
- [ ] Suite completa existente (regresión)
- [ ] Visual: light/dark, modal, responsive, teclado

## 6. Excepciones documentadas

1. **Selectores de período tipo `select`** (`$period` en CollectionsTrendChartWidget y ExpensesOverviewWidget; filtros rápidos tipo toggle en tablas): no son date pickers, no se reemplazan.
2. **`target_month` (m/Y)**: sigue siendo un DatePicker de fecha completa con display `MM/YYYY`; el servidor normaliza a `startOfMonth()`. No se creó un componente MonthPicker separado para un único caso de uso.
3. **Displays de fecha de solo lectura** (badges, columnas de texto, timestamps): no son selectores; no se tocan.
4. **Filtros rápidos tipo toggle** en recursos (mes pasado/este mes/...): se mantienen junto al nuevo range filter; complementan, no duplican.

## 7. Problemas pendientes

- (ninguno bloqueante; ver §8 notas)

## 8. Notas de implementación

- (por completar durante la implementación)
