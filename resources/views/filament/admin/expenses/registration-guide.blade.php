@include('filament.admin.expenses.registration-styles')

<aside class="expense-guide" aria-label="Guía de registro">
    <header>
        <x-filament::icon icon="heroicon-o-information-circle" class="expense-guide-icon" />
        <div>
            <h2>Guía de registro</h2>
            <p>Información para configurar el gasto.</p>
        </div>
    </header>
    <section>
        <h3>Tipo de distribución</h3>
        <p>Determina cómo se repartirá el gasto entre los propietarios al generar los cobros.</p>
        @foreach ($distributionOptions as $value => $label)
            <div @class(['expense-guide-choice', 'is-selected' => $distribution === $value])>
                <h4>{{ $label }}</h4>
                <p>{{ match ($value) {
                    'equal_by_partner' => 'El monto se reparte en partes iguales entre los propietarios activos.',
                    'proportional_by_hectares' => 'El reparto considera la superficie de los lotes de cada propietario.',
                    'proportional_by_shares' => 'El reparto considera las acciones de cada propietario.',
                    'proportional_by_equivalent_area' => 'El reparto considera la superficie equivalente de las participaciones.',
                    'manual' => 'Permite incluir o excluir socios y definir el reparto por partes iguales, acciones, superficie equivalente, hectáreas o montos manuales. La suma debe coincidir con el total del gasto.',
                    default => '',
                } }}</p>
            </div>
        @endforeach
        <p class="expense-guide-context" role="status">
            {{ isset($distributionOptions[$distribution ?? '']) ? 'Distribución seleccionada: '.$distributionOptions[$distribution] : 'Selecciona un tipo de distribución para continuar.' }}
        </p>
    </section>
    <section>
        <h3>Gasto mensual (fijo)</h3>
        <p>Para gastos habituales de la comunidad, como administración, seguridad o servicios básicos.</p>
        <p class="expense-guide-context" role="status">
            {{ $isRecurring ? 'Activado · Serie mensual de hasta 12 instancias, incluida la primera.' : 'Desactivado · Gasto puntual.' }}
        </p>
        <p class="expense-guide-fine">
            @if ($operation === 'edit')
                La recurrencia no se cambia al editar. Las instancias futuras se gestionan desde el listado de gastos.
            @else
                Al activarlo, indica el fin de recurrencia. Se crearán las instancias mensuales al guardar.
            @endif
        </p>
    </section>
    <section>
        <h3>Gasto, cobro y egreso</h3>
        <p>Registrar un gasto no equivale a pagarlo. La distribución genera los cobros; el pago desde caja se registra por separado.</p>
    </section>
    @if ($operation === 'edit')
        <section>
            <h3>Documentos y comprobantes</h3>
            <p>
                @if ($attachmentsSavedWithExpense)
                    Adjunta los archivos nuevos con Guardar cambios. Eliminar o reemplazar un archivo existente se aplica de inmediato.
                @else
                    Adjunta los archivos nuevos con Guardar documentos. Eliminar o reemplazar un archivo existente se aplica de inmediato.
                @endif
            </p>
        </section>
    @endif
</aside>