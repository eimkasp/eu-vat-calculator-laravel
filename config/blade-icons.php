<?php

return [

    // Every page that renders a view registered all 1,288 Heroicons as <x-heroicon-…> tags, and nothing uses them.
    // Filament draws its icons with svg(), which works without the tags.
    'components' => [
        'disabled' => true,
        'default' => 'icon',
    ],

];
