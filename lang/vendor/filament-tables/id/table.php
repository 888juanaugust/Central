<?php

// Filament's Indonesian table strings do not yet name a yes/no column's hidden text; this fills
// in only that key (Laravel merges it with the package's own file).
return [
    'columns' => [
        'icon' => [
            'boolean' => [
                'true' => 'Ya',
                'false' => 'Tidak',
            ],
        ],
    ],
];
