# ChileanNumberInput — progreso

- [x] Revisión de arquitectura: TextInput Filament v5, cast existente, helper público sin cambios.
- [x] Inventario global de inputs: resources admin/owner, relation managers, acciones/repeaters, páginas, vistas Alpine e importadores.
- [x] Evaluación de máscara: `$money()` filtra caracteres en lugar de validar la entrada completa; no sirve para rechazar clipboard ambiguo.
- [x] Mejoras del modo entero: miles automáticos, signo, selección, cursor lógico, borrado y clipboard atómico.
- [x] Compatibilidad decimalAmount (2) / surface (4): validación y precisión sin redondeo.
- [x] Protección histórica: solo lectura, hint, ausencia de editor/máscara y valor original incluso ante manipulación.
- [x] Migración global del componente: todos los Schema existentes usan ChileanNumberInput; el editor Alpine reutiliza sus atributos y motor.
- [x] Limpieza de código legacy: retiradas las tres máscaras `$money()` y el formateo editable duplicado en el modal.
- [x] Tests automatizados PHP, Node y regresión enfocada (resultados debajo).
- [x] Tests de browser: Chromium real con Alpine instalado, eventos nativos y clipboard; no sustituye un recorrido HTTP completo de los paneles.
- [x] Auditoría final: diff y regresión ampliada verificados; limitaciones y prueba ajena fallida registradas abajo.

## Decisiones y límites

- Editor JS único, registrado inline mediante FilamentAsset para ambos paneles, sin publicación de assets ni build extra. Atributos suministrados por ChileanNumberInput; se mantienen ChileanNumberStateCast y el contrato de ChileanNumber.
- Enteros con signo, separadores automáticos, validación estricta del clipboard antes de mutar y cursor por posición lógica (sin puntos). Aritmética de formato exclusivamente sobre strings.
- Rechazo con validación nativa (`setCustomValidity`/`reportValidity`) conservando estado previo. El servidor valida por modo; no confía en JavaScript.
- Inventario: los campos monetarios/superficies Filament ya usan el componente. Única excepción detectada: editor de distribución personalizada Alpine (filas dinámicas no pertenecientes a un Schema); reutilizará atributos/editor central con modo decimal, conservando el contrato de cálculos existente.
- No migrar IDs, años/meses, porcentajes, cantidades de acciones, orden ni límites de archivos. Las columnas/infolists/widgets son salida, no entradas.
- Corrección de filas de importación debe conservar texto crudo y diagnósticos del importador: no imponer máscara global ni cambiar su contrato de normalización.
- Un punto tecleado en una frontera de agrupación no duplica el punto ya automático. El clipboard completo sí debe tener grupos válidos; `1000.50` nunca se acepta como pegado. Arrastrar texto al campo se rechaza para evitar reemplazos inesperados y diferencias de caret entre navegadores.
- Feedback de rechazo mediante validación nativa del input; una nueva edición válida limpia el mensaje. El editor no escribe datos del dominio ni cambia permisos, constraints ni callbacks reactivos.

## Inventario verificado

| Ruta bajo `app/Filament` | Entradas y modo |
| --- | --- |
| `Resources/Lotes/LoteResource` | `valor_lote` entero; `metros_cuadrados` surface |
| `Admin/Resources/CollectionResource` | `amount` entero en formulario, asignación manual/repeater y acciones (3 declaraciones) |
| `Owner/Resources/Collections/MyCollectionsResource` | `amount` entero |
| `Admin/Resources/ExpenseResource` | `amount` entero en formulario y acciones (4 declaraciones) |
| `Admin/Resources/ExpenseFundingPayments/ExpenseFundingPaymentResource` | `amount` entero en formulario/acciones (3 declaraciones) |
| `Admin/Resources/ExpenseResource/RelationManagers/FundingCollectionsRelationManager` | `amount` entero en acciones (2 declaraciones) |
| `Admin/Resources/CommunitySettingResource` | `square_meters_per_share` surface en formulario y modal |
| `Admin/Resources/ShareHoldingResource` | `amount` decimalAmount |
| `Admin/Resources/ShareContributionResource` | `corrected_amount` decimalAmount |
| `Admin/Pages/HistoricalReconciliation` | helper `amountField`: decimalAmount en consulta, comparación, pago, asignaciones y ajuste |
| `resources/views/filament/admin/expenses/custom-distribution.blade.php` | input de fila Alpine: atributos centrales en modo 2; se conserva contrato histórico del reparto y su parser de valores DB |

Las búsquedas globales incluyeron `app/`, `resources/`, recursos base/admin/owner, filtros, repeaters, acciones y vistas. Excepciones ajenas: opacidad de mapas, fechas, datos de perfil, formularios de contacto y texto crudo de corrección de importaciones. No se detectaron otros inputs monetarios editables ni máscaras duplicadas; salidas `money()`/`numeric()` permanecen intactas.

## Verificación y pendientes

- `php artisan test --compact --filter=ChileanNumberInputTest`: 13 pruebas / 217 aserciones aprobadas. Incluye DB para entero, centavos y superficies de 4 decimales; cast y estado Livewire, valores null/vacío/cero, signo, importes mayores a MAX_SAFE_INTEGER, rechazo server-side y registro único del asset compatible con publicación.
- `node --test tests/js/chilean-number-input.test.mjs`: 9/9 aprobadas, incluida edición al medio, límites de agrupación, clipboard inválido y precisión.
- Browser sin dependencias adicionales: `EDGE_PATH` debe apuntar a un ejecutable Chromium compatible; `node --test tests/js/chilean-number-input.browser.test.mjs`: 1/1 aprobada usando Chromium local `chromium-1248`. Carga el Alpine del Livewire instalado y verifica sincronización Alpine, editor de filas dinámicas, clipboard, cursor, borrado nativo y readonly. La instalación Edge del host terminó sin endpoint de DevTools; no se afirma compatibilidad probada con ese ejecutable.
- Primera regresión ampliada: 77 aprobadas de 78; error ajeno en `FilamentExpenseResourcesTest::test_recurring_form_creates_series_and_future_actions_delegate` línea 156. Busca título exacto `Serie UI`, pero `RecurringExpenseService::createRecurringSeries()` agrega sufijo mensual al título. El problema ya estaba señalado en el tracking de importaciones; no se cambia código/expectativas de recurrencia en esta tarea.
- Regresión final ampliada: **134 pruebas / 1524 aserciones aprobadas**, excluyendo únicamente esa prueba conocida. Filtro: `^(?!.*test_recurring_form_creates_series_and_future_actions_delegate).*(ChileanNumberInputTest|FilamentExpenseResourcesTest|FilamentCollectionResourceTest|FilamentExpenseFundingPaymentResourceTest|ShareContributionFilamentTest|HistoricalReconciliationUiTest|NegativeCashExpenseTest|ShareFinancialIntegrationTest|ShareFilamentTest|FinancialImportUiTest|FinancialFundingPaymentImportUiTest)`.
- `php vendor/bin/pint --dirty --format agent` y `git diff --check`: aprobados.
- Pendientes: recorrido E2E HTTP en ambos paneles, dispositivos móviles/IME, revisión visual del feedback y suite PHP completa (ofrecer su ejecución al usuario; la prueba ajena conocida seguirá requiriendo seguimiento). El comportamiento de undo/redo nativo no forma parte de la verificación realizada.
