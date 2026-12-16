{{-- Toolbar de Gastos en 3 grupos (CSS se inyecta en <head> del panel admin vía
     HEAD_END, igual que lf-datepicker-assets; no dentro del toolbar porque el
     morph de Livewire convierte el <style> en texto visible):
     1) acciones de selección masiva (izquierda)
     2) selector de vistas (Actuales e históricos / Programados / Mensuales / Todos) centrado
     3) filtros, columnas y búsqueda (búsqueda al final, derecha) --}}
<style>
    .fi-ta-header-toolbar:has(.lf-expense-scope) {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }

    /* El contenedor de acciones izquierdo se aplana: sus hijos se unen a la barra */
    .fi-ta-header-toolbar:has(.lf-expense-scope) > .fi-ta-actions {
        display: contents;
    }

    /* Grupo 2: el selector de vistas queda centrado entre los otros dos grupos */
    .fi-ta-header-toolbar:has(.lf-expense-scope) .lf-expense-scope-start {
        margin-inline-start: auto;
    }

    .fi-ta-header-toolbar:has(.lf-expense-scope) .lf-expense-scope-end {
        margin-inline-end: auto;
    }

    /* Grupo 3: reordena la zona derecha (filtros, columnas, búsqueda) */
    .fi-ta-header-toolbar:has(.lf-expense-scope) > div:not(.fi-ta-actions) {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .fi-ta-header-toolbar:has(.lf-expense-scope) .fi-ta-search-field {
        order: 3;
    }
</style>
