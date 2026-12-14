# Administración por lotes y acciones

Referencia funcional de la administración de la comunidad, tenencias de acciones
y criterios de distribución. La lógica vive en servicios de dominio; este
documento describe el comportamiento implementado.

## Modalidades

No hay multitenancy: la caja, los propietarios y los cierres pertenecen a una
sola comunidad por instalación. La configuración (`CommunitySetting`) soporta
tres modalidades:

| Modalidad | Navegación | Nuevas distribuciones |
| --- | --- | --- |
| `lots` (predeterminada) | Lotes y mapas; conserva el flujo anterior | Igualitaria con asignaciones activas, hectáreas reales |
| `shares` | Acciones, sin lotes ni mapas en el menú | Igualitaria entre todos los propietarios registrados, acciones, superficie equivalente |
| `mixed` | Acciones, lotes y mapas | Igualitaria entre titulares de acciones vigentes o asignaciones activas, acciones, superficie equivalente, hectáreas reales |

El criterio manual se conserva, pero su generación sigue sin estar implementada.
Las asignaciones activas de lotes conservan exactamente la elegibilidad anterior.
Para acciones son elegibles tenencias `active` con cantidad positiva. Una base proporcional
vacía se rechaza sin emitir cobros. En modo mixto nunca se suman acciones y lotes como una sola base.

## Operación de acciones

1. Configurar modalidad, m² por acción, precisión (0–4 decimales) y total autorizado opcional.
2. Registrar propietarios sin necesidad de asociarles terrenos.
3. En **Acciones**, registrar adquisiciones con cantidad, fecha y motivo.
4. Usar **Ajustar** para rectificar cantidad o activar/inactivar; **Transferir** para ceder
   una cantidad a otro propietario. Cada operación tiene clave idempotente, administrador
   y movimientos auditables. No se permite eliminación desde la aplicación.
5. Crear y distribuir gastos mediante el recurso existente; cobrar y aplicar recaudaciones normalmente.
6. Consultar participaciones e historial en la ficha del propietario y en **Mis acciones**
   del portal, aislado al titular autenticado.

### Importación de saldos de acciones

El wizard **Importar acciones** (`ImportShares`, grupo «Importaciones») incorpora
saldos iniciales por RUT desde CSV/XLSX. Cada fila crea la tenencia histórica del
propietario; si trae monto se registra además la apertura de aporte
(`ShareContributionService::recordOpening`); sin monto queda como saldo histórico
con aporte desconocido (`ShareHoldingService::initializeHistorical`).

Columnas de la plantilla: `rut`, `quantity`, `amount` (vacío = desconocido),
`estado`, `reference_date`, `notes`.

- **`estado`** indica si las acciones importadas quedan `activa` o `inactiva`
  (vacío = `activa`; se acepta en minúsculas o mayúsculas). Un valor distinto
  se rechaza como error de fila. Aplica a ambas rutas (con y sin aporte).
- Las tenencias inactivas importadas no participan del reparto, pero sí consumen
  el total autorizado, igual que las inactivas registradas manualmente.
- El estado queda registrado en el request de idempotencia y en el contexto del
  movimiento `historical_opening`. Reimportar la misma fila con un estado distinto
  se detecta como cambio y exige revisión; con el mismo estado se omite (`skip`).
- Registros importados antes de esta columna (sin estado almacenado) se
  interpretan como `activa`, por lo que la reimportación idéntica sigue omitiéndose.

La superficie equivalente es `cantidad × m²_por_acción` de cada adquisición, sumada por titular.
La equivalencia queda congelada al adquirir y se conserva al transferir. Un cambio de
configuración rige para adquisiciones posteriores, con historial de valores anteriores,
nuevos, motivo y administrador. Por ello, si existen distintas equivalencias históricas,
el reparto por superficie equivalente puede diferir del reparto por cantidad de acciones.
Las tenencias inactivas no participan del reparto, pero siguen consumiendo el total autorizado.
Los ajustes a cero conservan el registro y sus movimientos.

La aritmética usa decimales exactos (`Brick\Math`). Los centavos residuales se asignan por
mayor residuo y, en empate, por ID de propietario. No se emiten cobros de importe cero.
`PartnerCharge.distribution_snapshot` conserva base individual, total elegible,
equivalencias y adquisiciones utilizadas, criterio, redondeo e importe.
La base se toma al generar cobros; no se reconstruye retroactivamente según la fecha del gasto.
Los criterios antiguos mantienen sus cálculos existentes y también guardan un snapshot.
En estados de cuenta, consolidar es un traspaso: no suma otra emisión ni otro incremento
de deuda en el historial. El desglose de deuda excluye originales ya consolidados.
El snapshot contable conserva su métrica bruta de movimientos emitidos y traspasados.

## Transiciones y compatibilidad

Cambiar modalidad solo habilita criterios y modifica navegación: no borra participaciones,
lotes, deudas, recaudaciones ni cierres. Antes de deshabilitar un criterio deben distribuirse
o cancelarse los gastos registrados que lo utilicen, incluidas instancias recurrentes.
No puede reducirse la precisión si hay fracciones incompatibles ni el total autorizado por debajo del emitido.
La configuración no modifica períodos cerrados ni recalcula cobros.

Se pueden registrar terrenos posteriormente usando el módulo existente y pasar a `mixed`.
No se crean lotes ficticios, no hay correspondencia obligatoria entre acciones y terrenos
ni ajuste automático entre sus superficies. En modo `lots`, el historial de acciones
permanece almacenado y accesible administrativamente, aunque no aparezca en el menú.

## Rutas técnicas

- Dominio: `app/Domain/Owners/Services/{CommunitySettingsService,ShareHoldingService}.php`.
- Distribución: `app/Domain/Expenses/Services/{ExpenseDistributionService,ChargeGenerationService}.php`.
- Modelos: `CommunitySetting`, `ShareHolding`, `ShareMovement`; revisiones en `community_setting_revisions`.
- Migración aditiva: `database/migrations/2026_11_17_142641_create_community_share_administration_tables.php`.
- UI: recursos administrativos `CommunitySettingResource` y `ShareHoldingResource`,
  recurso propietario `ShareHoldingResource` y relación `ShareHoldingsRelationManager`.
- Pruebas: `ShareAdministrationTest`, `ShareFilamentTest`, `ShareFinancialIntegrationTest`, `ChargeGenerationTest`.
- Importación de saldos: `app/Domain/Imports/Services/ShareOpeningImportService.php`,
  definición de columnas en `ImportDefinition::fields('shares')`, wizard `ImportShares`;
  pruebas `ShareOpeningImportTest`, `ShareContributionTest`.

```bash
php artisan test --compact tests/Feature/ShareAdministrationTest.php tests/Feature/ShareFilamentTest.php tests/Feature/ShareFinancialIntegrationTest.php tests/Feature/ChargeGenerationTest.php
```

## Límites conocidos

- La importación de acciones cubre solo saldos iniciales (apertura); adquisiciones,
  transferencias y ajustes posteriores se registran manualmente con auditoría.
  No se modificó el importador geográfico.
- Los reportes existentes de superficie real siguen mostrando lotes; la superficie
  equivalente se consulta por separado.
- MySQL requiere validación de migración y concurrencia en un entorno de ensayo; SQLite
  no reproduce bloqueos de fila ni la implementación de CHECK de MySQL.
- La reversión MySQL se bloquea si hay gastos o cobros con los nuevos criterios,
  para no invalidar su historial.
