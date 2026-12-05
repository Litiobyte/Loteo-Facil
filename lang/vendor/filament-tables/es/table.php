<?php

return [
    'actions' => [
        'open_bulk_actions' => [
            'label' => 'Acciones masivas',
        ],
        'column_manager' => [
            'label' => 'Columnas',
        ],
    ],
    'column_manager' => [
        'actions' => [
            'reset' => [
                'label' => 'Restablecer columnas',
            ],
        ],
    ],
    'filters' => [
        'actions' => [
            'reset' => [
                'label' => 'Restablecer filtros',
            ],
        ],
    ],
    'selection_indicator' => [
        'selected_count' => '{1} :count registro seleccionado|[2,*] :count registros seleccionados',
        'actions' => [
            'select_all' => [
                'label' => 'Seleccionar todos (:count)',
            ],
            'deselect_all' => [
                'label' => 'Deseleccionar todos',
            ],
        ],
    ],
];
