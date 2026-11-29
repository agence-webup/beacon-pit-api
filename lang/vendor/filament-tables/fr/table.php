<?php

return [
    'column_manager' => [
        'actions' => [
            'reorder' => [
                'label' => 'Réordonner la colonne',
            ],
            'move_up' => [
                'label' => 'Monter :column',
            ],
            'move_down' => [
                'label' => 'Descendre :column',
            ],
        ],
        'position' => 'Position :position sur :count.',
        'position_in_group' => 'Position :position sur :count dans :group.',
        'reordered' => ':column déplacée en position :position sur :count.',
        'reordered_deferred' => ':column déplacée en position :position sur :count. Appliquez les colonnes pour enregistrer vos changements.',
        'reordered_in_group' => ':column déplacée en position :position sur :count dans :group.',
        'reordered_in_group_deferred' => ':column déplacée en position :position sur :count dans :group. Appliquez les colonnes pour enregistrer vos changements.',
    ],
    'columns' => [
        'icon' => [
            'boolean' => [
                'true' => 'Oui',
                'false' => 'Non',
            ],
        ],
        'select' => [
            'loading_message' => 'Chargement…',
            'no_options_message' => 'Aucune option disponible.',
            'no_search_results_message' => 'Aucune option ne correspond à votre recherche.',
            'placeholder' => 'Sélectionner une option',
            'searching_message' => 'Recherche…',
            'search_prompt' => 'Commencez à saisir pour rechercher…',
        ],
        'editable' => [
            'saving' => 'Enregistrement de la modification…',
            'saved' => 'Modification enregistrée.',
            'failure' => 'L’enregistrement n’a pas pu être confirmé. Actualisez la page avant de réessayer.',
            'unavailable' => 'Cet élément ne peut plus être modifié.',
        ],
    ],
    'actions' => [
        'reorder_record' => [
            'label' => 'Réordonner l’élément :key',
        ],
        'toggle_record_content' => [
            'label' => 'Déplier ou replier l’élément :key',
        ],
        'move_record_up' => [
            'label' => 'Monter :label',
        ],
        'move_record_down' => [
            'label' => 'Descendre :label',
        ],
    ],
    'reordering' => [
        'position' => ':label, position :position sur :count.',
        'moved' => ':label déplacé en position :position sur :count.',
    ],
    'loading' => 'Chargement…',
    'result_count' => '{0} Aucun résultat|{1} :count résultat|[2,*] :count résultats',
];
